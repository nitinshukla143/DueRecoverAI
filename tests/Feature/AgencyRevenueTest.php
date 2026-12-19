<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AgencyRevenue;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgencyRevenueTest extends TestCase
{
    use RefreshDatabase;

    private int $home;

    private int $customer;

    private const Path = '/agency/revenue';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 1, 31)->setTime(12, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->home = DB::table('workspaces')->value('id');
        $this->customer = DB::table('workspace_customers')->value('id');
        DB::table('workspaces')->update(['agency_fee' => 10005, 'fee_currency' => 'USD']);
        config(['billing.domains' => '', 'billing.plans.free.invoices' => 50, 'billing.payouts.home' => null]);
    }

    private function contract(string $currency = 'USD'): int
    {
        DB::table('workspaces')->where('id', $this->home)->update(['fee_currency' => $currency]);
        $this->post(self::Path.'/contracts', ['business_id' => $this->home, 'customer_id' => $this->customer, 'currency' => $currency, 'fee' => 10005, 'reseller' => 'PARTNER', 'percent' => '10', 'start' => today()->toDateString(), 'terms' => 14, 'confirm' => 1])->assertSessionHasNoErrors();

        return DB::table('agency_contracts')->value('id');
    }

    private function issue(string $currency = 'USD'): object
    {
        $this->contract($currency);
        $this->artisan('agency:rebill')->assertSuccessful();

        return DB::table('agency_cycles')->first();
    }

    private function receipt(object $cycle, string $amount = '100.05'): void
    {
        $this->post("/invoices/$cycle->invoice_id/payments", ['reference' => 'receipt-'.$amount, 'amount' => $amount, 'paid_on' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    private function reserve(object $cycle, string $method = 'manual', int $expected = 1001): int
    {
        $this->post(self::Path.'/cycles/'.$cycle->id, ['method' => $method, 'expected' => $expected, 'confirm' => 1])->assertSessionHasNoErrors();

        return DB::table('agency_payouts')->max('id');
    }

    private function provider(): int
    {
        config(['billing.payouts' => ['home' => $this->home, 'key' => 'fixture', 'secret' => 'test', 'account' => 'demo', 'funds' => 'PARTNER:fa_example']]);
        $cycle = $this->issue('INR');
        $this->receipt($cycle);

        return $this->reserve($cycle, 'razorpayx');
    }

    public function test_due_billing_is_idempotent_and_preserves_month_end_anchor(): void
    {
        $cycle = $this->issue();
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseCount('agency_cycles', 1);
        $this->assertDatabaseHas('workspace_invoices', ['id' => $cycle->invoice_id, 'total' => 10005, 'issued_on' => '2026-01-31', 'due_on' => '2026-02-14']);
        $this->assertDatabaseHas('agency_contracts', ['next_on' => '2026-02-28']);
        $this->travel(28)->days();
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseCount('agency_cycles', 2);
        $this->assertDatabaseHas('agency_contracts', ['next_on' => '2026-03-31']);
        $this->put('/invoices/'.$cycle->invoice_id, [])->assertSessionHasErrors('invoice');
        $this->get(self::Path)->assertOk()->assertSee('Billing trends')->assertSee('USD 200.10');
    }

    public function test_unapproved_or_changed_fees_and_exhausted_limits_cannot_issue_invoices(): void
    {
        $this->artisan('agency:rebill')->assertSuccessful();
        $id = $this->contract();
        DB::table('workspaces')->update(['agency_fee' => 20000]);
        $this->artisan('agency:rebill')->assertFailed();
        DB::table('workspaces')->update(['agency_fee' => 10005]);
        config(['billing.plans.free.invoices' => 0]);
        $this->artisan('agency:rebill')->assertFailed();
        $this->post(self::Path.'/contracts/'.$id, ['action' => 'pause'])->assertSessionHasNoErrors();
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseCount('agency_cycles', 0);
    }

    public function test_partial_receipts_round_cumulatively_and_manual_settlement_cannot_repeat(): void
    {
        $cycle = $this->issue();
        $path = self::Path.'/cycles/'.$cycle->id;
        $this->post($path, ['method' => 'manual', 'expected' => 1001, 'confirm' => 1])->assertSessionHasErrors('payout');
        $this->receipt($cycle, '50.01');
        $id = $this->reserve($cycle, 'manual', 500);
        $this->post($path, ['method' => 'manual', 'expected' => 500, 'confirm' => 1])->assertSessionHasErrors('payout');
        $this->receipt($cycle, '50.04');
        $url = self::Path.'/payouts/'.$id;
        $this->post($url, ['action' => 'record', 'confirm' => 1])->assertSessionHasErrors('proof');
        $this->post($url, ['action' => 'record', 'proof' => 'bank-001', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'record', 'proof' => 'bank-002', 'confirm' => 1])->assertConflict();
        $row = app(AgencyRevenue::class)->cycles($this->home)->first();
        $this->assertSame(501, $row->available);
        $this->assertSame(9004, $row->net);
        $this->get(self::Path)->assertOk()->assertSee('bank-001')->assertSee('USD 90.04');
    }

    public function test_reservation_can_be_cancelled_before_dispatch(): void
    {
        $cycle = $this->issue();
        $this->receipt($cycle);
        $id = $this->reserve($cycle);
        $this->post(self::Path.'/payouts/'.$id, ['action' => 'cancel', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1001, app(AgencyRevenue::class)->cycles($this->home)->first()->available);
    }

    public function test_provider_transfer_requires_confirmation_and_matches_reference_amount_and_destination(): void
    {
        $id = $this->provider();
        $reference = DB::table('agency_payouts')->value('reference');
        $fields = ['reference_id' => $reference, 'currency' => 'INR', 'amount' => 1001, 'id' => 'pout_example', 'fund_account_id' => 'fa_example'];
        Http::fakeSequence()->push($fields + ['status' => 'processing'])->push($fields + ['status' => 'processed'])->push($fields + ['status' => 'reversed']);
        $url = self::Path.'/payouts/'.$id;
        $this->post($url, ['action' => 'send'])->assertSessionHasErrors('confirm');
        $this->post($url, ['action' => 'send', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'send', 'confirm' => 1])->assertConflict();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Payout-Idempotency', $reference) && $request['amount'] === 1001);
        $this->post($url, ['action' => 'check', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('agency_payouts', ['id' => $id, 'state' => 'paid']);
        $this->post($url, ['action' => 'check', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('agency_payouts', ['id' => $id, 'state' => 'reversed']);
        $this->assertSame(1001, app(AgencyRevenue::class)->cycles($this->home)->first()->available);
    }

    public function test_uncertain_payout_stays_reserved_without_automatic_retry(): void
    {
        Http::fake(['*' => Http::response(['id' => 'pout_unknown', 'status' => 'processed', 'amount' => 1])]);
        $id = $this->provider();
        $url = self::Path.'/payouts/'.$id;
        $this->post($url, ['action' => 'send', 'confirm' => 1])->assertSessionHasErrors('payout');
        $this->assertDatabaseHas('agency_payouts', ['state' => 'unknown']);
        $this->post($url, ['action' => 'cancel', 'confirm' => 1])->assertConflict();
        $this->post($url, ['action' => 'send', 'confirm' => 1])->assertConflict();
        Http::assertSentCount(1);
        $this->assertSame(0, app(AgencyRevenue::class)->cycles($this->home)->first()->available);
    }

    public function test_another_owner_cannot_manage_contracts_or_move_money(): void
    {
        $cycle = $this->issue();
        $this->receipt($cycle);
        $id = $this->reserve($cycle);
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get(self::Path)->assertOk()->assertDontSee('PARTNER');
        $this->post(self::Path.'/payouts/'.$id, ['action' => 'cancel', 'confirm' => 1])->assertNotFound();
        $this->post(self::Path.'/contracts/'.$cycle->contract_id, ['action' => 'pause'])->assertNotFound();
        $this->post(self::Path.'/cycles/'.$cycle->id, ['method' => 'manual', 'expected' => 1001, 'confirm' => 1])->assertNotFound();
    }

    public function test_brand_assets_are_validated_and_scoped_to_public_views(): void
    {
        $fields = ['brand_name' => 'Cove', 'brand_color' => '#116655', 'tagline' => 'A brighter studio', 'footer' => 'Questions? Contact the team.'];
        $this->put('/agency/settings', $fields + ['logo' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $logo = UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $this->put('/agency/settings', $fields + ['logo' => $logo])->assertSessionHasNoErrors();
        $this->post('/agency/links', ['scope' => 'business', 'days' => 1])->assertSessionHasNoErrors();
        $url = session('client_url_'.$this->home);
        $this->get($url)->assertOk()->assertSee('A brighter studio')->assertSee('data:image/png;base64,')->assertSee($fields['footer']);
        $this->put('/agency/settings', $fields + ['remove_logo' => 1])->assertSessionHasNoErrors();
        $this->get($url)->assertDontSee('data:image/png;base64,');
    }

    public function test_fee_edits_pause_future_billing_without_changing_earned_commission(): void
    {
        $cycle = $this->issue();
        $this->receipt($cycle);
        $this->put('/agency/settings', ['brand_name' => 'Agency', 'brand_color' => '#111122', 'agency_fee' => '220.00'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('agency_contracts', ['enabled' => false]);
        $this->travel(40)->days();
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseCount('agency_cycles', 1);
        $this->assertSame(1001, app(AgencyRevenue::class)->cycles($this->home)->first()->earned);
    }

    public function test_billing_home_issues_child_fees_separately_by_currency(): void
    {
        $this->issue();
        $this->post('/agency/businesses', ['name' => 'East', 'currency' => 'JPY', 'locale' => 'en', 'timezone' => 'Asia/Tokyo'])->assertSessionHasNoErrors();
        $child = DB::table('workspaces')->max('id');
        $this->get(self::Path)->assertForbidden();
        $this->put('/agency/settings', ['brand_name' => 'East', 'brand_color' => '#112233', 'agency_fee' => '500'])->assertSessionHasNoErrors();
        $this->post('/agency/switch/'.$this->home)->assertRedirectToRoute('dashboard');
        $this->post(self::Path.'/contracts', ['business_id' => $child, 'customer_id' => $this->customer, 'currency' => 'JPY', 'fee' => 500, 'reseller' => 'PARTNER', 'percent' => '20', 'start' => today()->toDateString(), 'terms' => 7, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseHas('workspace_invoices', ['workspace_id' => $this->home, 'currency' => 'JPY', 'total' => 500]);
        $report = $this->get(self::Path)->assertOk()->assertSee('JPY 500')->assertSee('USD 100.05');
        $this->assertCount(2, $report->viewData('resellers')['PARTNER']);
    }
}
