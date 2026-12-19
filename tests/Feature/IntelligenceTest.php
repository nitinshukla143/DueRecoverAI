<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-04-01 01:00 UTC'));
        config(['services.openai.key' => null]);
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    private function id(int $number): int
    {
        return DB::table('workspace_invoices')->where('number', 'DR-'.$number)->value('id');
    }

    private function row(int $number): array
    {
        return $this->get('/intelligence')->assertOk()->viewData('rows')->getCollection()->firstWhere('number', 'DR-'.$number);
    }

    private function ai(string $first = 'partial'): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['first' => $first, 'alternative' => 'routing'])]]]],
        ])]);
    }

    private function requestData(array $row): array
    {
        return ['fingerprint' => $row['fingerprint'], 'group' => 'all', 'page' => 1];
    }

    public function test_priorities_separate_held_promised_and_estimated_money(): void
    {
        $view = $this->get('/intelligence')->assertOk()->assertViewHas('promised', 127500)->assertViewHas('estimated', 152500)
            ->assertSee('2026-04-07')->assertSee('Median delay of 2 days')->assertDontSee('DR-101')->assertDontSee('Ask AI');
        $this->assertSame(5, $view->viewData('rows')->total());
        $this->get('/intelligence?group=follow')->assertSee('DR-105')->assertDontSee('DR-106')->assertDontSee('DR-107');
        $this->assertSame('Open dispute', $this->row(107)['reason']);
        $this->assertSame('Active promise', $this->row(106)['reason']);
        $this->assertSame('Partial payment', $this->row(105)['reason']);
        $this->assertNull($this->row(105)['expected']);
        $this->assertDatabaseCount('workspace_ai_usage', 0);
    }

    public function test_paid_portion_of_promise_and_estimate_never_overlap(): void
    {
        $id = $this->id(108);
        DB::table('workspace_recovery')->insert(['invoice_id' => $id, 'kind' => 'reply', 'state' => 'confirmed', 'amount' => 40000, 'balance' => 152500,
            'promised_on' => '2026-04-04', 'body' => 'Part', 'source' => 'Manual']);
        $this->post("/invoices/$id/payments", ['amount' => '100', 'reference' => 'Test-1', 'paid_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->get('/intelligence')->assertViewHas('promised', 157500)->assertViewHas('estimated', 112500);
        $this->post("/invoices/$id/payments", ['amount' => '300', 'reference' => 'Test-2', 'paid_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->assertSame('Promise covered', $this->row(108)['reason']);
        $this->post("/invoices/$id/payments", ['amount' => '1125', 'reference' => 'Last', 'paid_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->get('/intelligence')->assertDontSee('DR-108')->assertViewHas('estimated', 0);
    }

    public function test_missed_promises_take_precedence_only_after_the_workspace_day_ends(): void
    {
        DB::table('workspaces')->update(['timezone' => 'America/New_York']);
        DB::table('workspace_recovery')->where('invoice_id', $this->id(106))->update(['promised_on' => '2026-03-31']);
        $this->assertSame('Active promise', $this->row(106)['reason']);
        $this->travel(4)->hours();
        $this->get('/intelligence?group=follow')->assertSeeInOrder(['DR-106', 'Missed promise', 'DR-105']);
        $this->travel(10)->days();
        $this->get('/intelligence')->assertSee('typical payment date passed')->assertViewHas('estimated', 0);
    }

    public function test_pending_reviews_and_uncertain_payments_prevent_duplicate_outreach(): void
    {
        $id = $this->id(105);
        $this->post("/invoices/$id/recovery", ['kind' => 'reply', 'body' => 'Checking', 'received_on' => '2026-04-01', 'manual' => 1]);
        $this->assertSame('Pending review', $this->row(105)['reason']);
        DB::table('invoice_checkouts')->insert(['invoice_id' => $id, 'provider' => 'stripe', 'reference' => fake()->uuid(), 'amount' => 1000, 'currency' => 'USD', 'status' => 'review', 'expires_at' => now()]);
        $this->assertSame('Check provider', $this->row(105)['reason']);
        $this->get('/intelligence?group=follow')->assertDontSee('DR-105');
    }

    public function test_delivery_cooldown_and_schedule_are_respected(): void
    {
        $id = $this->id(105);
        $draft = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $id, 'kind' => 'reminder', 'state' => 'approved', 'balance' => 75000, 'body' => 'Example', 'source' => 'Fixture']);
        DB::table('workspace_communications')->insert(['recovery_id' => $draft, 'authorized_by' => auth()->id(), 'live' => true, 'recipient' => 'example@example.test',
            'channel' => 'email', 'body' => 'Example', 'timezone' => 'UTC', 'step' => 1, 'scheduled_at' => now(), 'updated_at' => now()]);
        $this->assertSame('Follow-up planned', $this->row(105)['reason']);
        DB::table('workspace_communications')->update(['status' => 'accepted']);
        $this->assertSame('Recent reminder', $this->row(105)['reason']);
        $this->travel(48)->hours();
        $this->assertSame('follow', $this->row(105)['group']);
        DB::table('workspace_communications')->update(['status' => 'unknown']);
        $this->assertSame('Delivery uncertain', $this->row(105)['reason']);
    }

    public function test_ai_uses_only_minimal_signals_and_does_not_send_or_mutate_the_ledger(): void
    {
        $this->ai();
        $row = $this->row(105);
        $this->post('/intelligence/'.$row['id'].'/strategy', $this->requestData($row))->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/intelligence')->assertSee('AI strategy')->assertSee('person who approves payment');
        Http::assertSent(function (Request $request): bool {
            $facts = json_decode($request['input'], true);
            $this->assertSame(['signals', 'allowed_tactics'], array_keys($facts));
            $this->assertSame(['days_overdue', 'partially_paid', 'missed_promise', 'settled_count', 'median_delay_days', 'past_typical_date'], array_keys($facts['signals']));

            return $request['store'] === false && ! str_contains($request->body(), 'Juniper') && ! str_contains($request->body(), 'DR-105');
        });
        $this->assertDatabaseCount('workspace_ai_usage', 1);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->assertDatabaseCount('workspace_communications', 0);
        $this->assertDatabaseCount('workspace_recovery', 2);
    }

    public function test_stale_and_held_requests_are_refused_before_spending_quota(): void
    {
        $this->ai();
        $row = $this->row(105);
        $id = $row['id'];
        $this->post("/invoices/$id/payments", ['amount' => '1', 'reference' => 'New', 'paid_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->post("/intelligence/$id/strategy", $this->requestData($row))->assertSessionHasErrors('strategy');
        $this->post('/intelligence/'.$this->id(107).'/strategy', $this->requestData($this->row(107)))->assertSessionHasErrors('strategy');
        config(['billing.plans.free.ai' => 0]);
        $this->post("/intelligence/$id/strategy", $this->requestData($this->row(105)))->assertSessionHasErrors('plan');
        Http::assertNothingSent();
        $this->assertDatabaseCount('workspace_ai_usage', 0);
    }

    public function test_invalid_model_choice_fails_closed_and_local_advice_remains(): void
    {
        $this->ai('invented');
        $row = $this->row(105);
        $this->post('/intelligence/'.$row['id'].'/strategy', $this->requestData($row))->assertSessionHasErrors('assistant');
        $this->get('/intelligence')->assertSee('Acknowledge the receipt')->assertDontSee('invented');
        $this->assertDatabaseCount('workspace_ai_usage', 1);
    }

    public function test_currency_selection_and_owner_scope_are_enforced(): void
    {
        DB::table('workspace_invoices')->where('number', 'DR-101')->update(['currency' => 'EUR']);
        $this->get('/intelligence?currency=USD')->assertViewHas('estimated', 0);
        $this->get('/intelligence?currency=EUR')->assertDontSee('DR-105');
        $this->get('/intelligence?currency=JPY')->assertSessionHasErrors('currency');
        $id = $this->id(105);
        auth()->logout();
        $this->flushSession();
        $this->get('/intelligence')->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Other', 'currency' => 'GBP', 'locale' => 'en', 'timezone' => 'UTC']);
        $this->get('/intelligence')->assertOk()->assertSee('No invoices in this view')->assertDontSee('Juniper');
        $this->post("/intelligence/$id/strategy")->assertNotFound();
    }

    public function test_active_checkout_pauses_forecast_and_advice_until_expiry(): void
    {
        DB::table('invoice_checkouts')->insert(['invoice_id' => $this->id(108), 'provider' => 'stripe', 'reference' => fake()->uuid(), 'amount' => 1000, 'currency' => 'USD', 'status' => 'pending', 'expires_at' => now()->addMinutes(40)]);
        $this->get('/intelligence')->assertViewHas('estimated', 0)->assertSee('Checkout open');
        $this->travel(41)->minutes();
        $this->get('/intelligence')->assertViewHas('estimated', 152500)->assertDontSee('Checkout open');
    }

    public function test_ai_selection_is_withheld_if_balance_changes_before_display(): void
    {
        $this->ai();
        $row = $this->row(105);
        $this->post('/intelligence/'.$row['id'].'/strategy', $this->requestData($row))->assertRedirect();
        DB::table('workspace_payments')->where('invoice_id', $row['id'])->increment('amount', 100);
        $this->get('/intelligence')->assertSee('earlier AI suggestion has been withheld')->assertDontSee('person who approves payment');
    }

    public function test_older_and_then_larger_overdue_invoices_rank_first_with_bounded_queries(): void
    {
        $bill = (array) DB::table('workspace_invoices')->find($this->id(105));
        unset($bill['id']);
        foreach (range(1, 20) as $n) {
            DB::table('workspace_invoices')->insert(['number' => 'BULK-'.$n, 'total' => $n * 100, 'due_on' => '2026-03-15'] + $bill);
        }
        DB::enableQueryLog();
        $response = $this->get('/intelligence?group=follow')->assertOk()->assertSeeInOrder(['DR-105', 'BULK-20', 'BULK-19']);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(21, $response->viewData('rows')->total());
        $this->assertLessThanOrEqual(10, $queries);
        $this->get('/intelligence?group=follow&page=3')->assertSee('BULK-1')->assertDontSee('DR-105');
    }
}
