<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AgencyRevenue;
use App\Services\PaymentReview;
use App\Services\ResellerPayout;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PaymentReviewTest extends TestCase
{
    use RefreshDatabase;

    private int $home;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 1, 10)->setTime(10, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->home = DB::table('workspaces')->value('id');
        DB::table('workspaces')->update(['agency_fee' => 10000, 'fee_currency' => 'USD']);
        config(['collections.workspace_id' => $this->home, 'collections.stripe' => ['secret' => 'sk_test_fixture', 'webhook' => 'test'], 'collections.recurring_webhook' => 'stripe-test', 'billing.plans.free.invoices' => 50]);
        $this->post('/agency/revenue/contracts', ['business_id' => $this->home, 'customer_id' => DB::table('workspace_customers')->value('id'), 'fee' => 10000, 'currency' => 'USD', 'reseller' => 'COVE', 'percent' => '10', 'terms' => 0, 'start' => today()->toDateString(), 'confirm' => 1])->assertSessionHasNoErrors();
        $this->artisan('agency:rebill')->assertSuccessful();
        $invoice = DB::table('agency_cycles')->value('invoice_id');
        $ref = (string) Str::uuid();
        DB::table('invoice_checkouts')->insert(['invoice_id' => $invoice, 'provider' => 'stripe', 'status' => 'paid', 'reference' => $ref, 'payment_id' => 'pi_case', 'amount' => 10000, 'currency' => 'USD', 'expires_at' => now()]);
        $id = DB::table('workspace_payments')->insertGetId(['invoice_id' => $invoice, 'reference' => 'Online-'.$ref, 'amount' => 10000, 'paid_on' => today()]);
        $this->url = '/payment-review/'.$id;
        Http::preventStrayRequests();
    }

    private function refund(): array
    {
        return ['action' => 'refund', 'amount' => '25.50', 'confirm' => 1, 'reference' => (string) Str::uuid()];
    }

    private function event(string $type, array $object, string $id = 'evt_case'): TestResponse
    {
        $body = json_encode(['type' => $type, 'id' => $id, 'livemode' => false, 'data' => ['object' => $object + ['payment_intent' => 'pi_case']]], JSON_THROW_ON_ERROR);
        $stamp = now()->timestamp;

        return $this->call('POST', '/webhooks/agency/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$stamp,v1=".hash_hmac('sha256', $stamp.'.'.$body, 'stripe-test')], $body);
    }

    private function cycle(): object
    {
        return app(AgencyRevenue::class)->cycles($this->home)->first();
    }

    public function test_partial_refund_is_idempotent_and_adjusts_commission_without_reopening_invoice(): void
    {
        $input = $this->refund();
        Http::fake(function (Request $request) use ($input) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => [], 'has_more' => false]);
            }
            $this->assertTrue($request->hasHeader('Idempotency-Key', 'refund-'.$input['reference']));
            $this->assertSame(2550, $request['amount']);

            return Http::response(['id' => 're_123', 'status' => 'succeeded', 'currency' => 'usd'] + $request->data());
        });
        $this->post($this->url, ['confirm' => 0] + $input)->assertSessionHasErrors('confirm');
        $this->post($this->url, $input)->assertSessionHasNoErrors();
        $this->post($this->url, $input)->assertSessionHasNoErrors();
        $this->post($this->url, ['amount' => '75'] + $this->refund())->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payment_cases', 1);
        $this->assertSame(745, $this->cycle()->earned);
        $this->assertEquals(0, $this->cycle()->due);
        $this->get('/payment-review')->assertOk()->assertSee('74.50');
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->method() === 'POST'));
    }

    public function test_unknown_refund_holds_further_requests_until_reconciled(): void
    {
        $input = $this->refund();
        $empty = ['has_more' => false, 'data' => []];
        $refund = ['id' => 're_external', 'payment_intent' => 'pi_case', 'amount' => 2550, 'currency' => 'usd', 'metadata' => ['due_request' => $input['reference']], 'status' => 'succeeded'];
        Http::fakeSequence()->push($empty)->push($empty)->push([], 503)->push($empty)->push($empty)->push(['data' => [$refund], 'has_more' => false])->push($empty);
        $this->post($this->url, $input)->assertStatus(502);
        $this->assertDatabaseHas('payment_cases', ['state' => 'unknown']);
        $this->post($this->url, $this->refund())->assertSessionHasErrors('amount');
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertDatabaseCount('payment_cases', 1);
        $this->assertDatabaseHas('payment_cases', ['state' => 'succeeded', 'open' => false]);
    }

    public function test_dispute_holds_approved_commission_and_verified_loss_reduces_net(): void
    {
        $payout = app(ResellerPayout::class);
        $payout->approve($this->home, $this->cycle()->id, User::first()->id, 'manual', 1000);
        $empty = ['has_more' => false, 'data' => []];
        $dispute = ['id' => 'dp_123', 'payment_intent' => 'pi_case', 'currency' => 'usd', 'amount' => 10000, 'evidence_details' => ['due_by' => now()->addDays(5)->timestamp]];
        Http::fakeSequence()->push($empty)->push(['has_more' => false, 'data' => [['status' => 'needs_response'] + $dispute]])->push($empty)->push(['has_more' => false, 'data' => [['status' => 'lost'] + $dispute]]);
        $this->event('charge.dispute.created', $dispute)->assertNoContent();
        $this->event('charge.dispute.created', $dispute)->assertNoContent();
        $this->get('/payment-review?open=1')->assertOk()->assertSee('Evidence due');
        try {
            $payout->act($this->home, DB::table('agency_payouts')->value('id'), 'record', 'proof');
            $this->fail('Held payout was released');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->event('charge.dispute.closed', $dispute, 'evt_closed')->assertNoContent();
        $this->assertEquals(0, $this->cycle()->collected);
        $this->assertSame(-1000, $this->cycle()->available);
        Http::assertSentCount(4);
    }

    public function test_fraud_warning_requires_documented_review_and_does_not_reverse_money(): void
    {
        $this->event('radar.early_fraud_warning.created', ['id' => 'issfr_123', 'fraud_type' => 'card_testing'])->assertNoContent();
        $this->assertEquals(0, $this->cycle()->available);
        $input = ['action' => 'note', 'case' => DB::table('payment_cases')->value('id'), 'clear' => 1];
        $this->post($this->url, $input)->assertSessionHasErrors('note');
        $this->post($this->url, $input + ['note' => 'Reviewed in provider dashboard'])->assertSessionHasNoErrors();
        $this->assertSame(1000, $this->cycle()->available);
        Http::assertNothingSent();
    }

    public function test_wrong_currency_cannot_reduce_net(): void
    {
        Http::fakeSequence()->push(['has_more' => false, 'data' => [['id' => 're_invalid', 'payment_intent' => 'pi_case', 'currency' => 'inr', 'amount' => 10000, 'status' => 'succeeded']]]);
        $this->event('refund.created', [])->assertStatus(502);
        $this->assertDatabaseCount('payment_cases', 0);
    }

    public function test_other_owner_cannot_read_or_refund_receipt(): void
    {
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/payment-review')->assertOk()->assertDontSee('pi_case');
        $this->post($this->url, $this->refund())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_won_dispute_releases_commission_without_changing_gross(): void
    {
        $empty = ['has_more' => false, 'data' => []];
        $case = ['id' => 'dp_win', 'payment_intent' => 'pi_case', 'amount' => 10000, 'currency' => 'usd'];
        Http::fakeSequence()->push($empty)->push(['has_more' => false, 'data' => [['status' => 'under_review'] + $case]])->push($empty)->push(['has_more' => false, 'data' => [['status' => 'won'] + $case]]);
        $this->event('charge.dispute.created', $case)->assertNoContent();
        $this->assertSame(0, $this->cycle()->available);
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(1000, $this->cycle()->available);
        $this->assertDatabaseHas('payment_cases', ['state' => 'won', 'open' => false]);
    }

    public function test_repeated_split_checkouts_raise_one_review_without_reversing_receipts(): void
    {
        $invoice = DB::table('agency_cycles')->value('invoice_id');
        DB::table('workspace_payments')->where('invoice_id', $invoice)->update(['created_at' => now(), 'amount' => 2500]);
        DB::table('invoice_checkouts')->where('invoice_id', $invoice)->update(['amount' => 2500]);
        $review = app(PaymentReview::class);
        for ($n = 2; $n <= 4; $n++) {
            $ref = (string) Str::uuid();
            DB::table('invoice_checkouts')->insert(['invoice_id' => $invoice, 'provider' => 'stripe', 'status' => 'paid', 'reference' => $ref, 'payment_id' => 'pi_case'.$n, 'amount' => 2500, 'currency' => 'USD', 'expires_at' => now()]);
            DB::table('workspace_payments')->insert(['invoice_id' => $invoice, 'reference' => 'Online-'.$ref, 'amount' => 2500, 'paid_on' => today(), 'created_at' => now()]);
            $review->screenCheckout($this->home, $invoice, $ref);
            $this->assertDatabaseCount('payment_cases', $n === 4 ? 1 : 0);
        }
        $review->screenCheckout($this->home, $invoice, $ref);
        $this->assertDatabaseCount('payment_cases', 1);
        $this->assertSame(0, $this->cycle()->available);
        $this->assertEquals(10000, $this->cycle()->collected);
    }
}
