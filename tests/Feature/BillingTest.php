<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Subscriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Blue Studio', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'America/New_York'];

    private const STRIPE = ['provider' => 'stripe', 'plan' => 'starter'];

    private User $owner;

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-04-01 02:00 UTC'));
        config(['billing.admins' => [], 'billing.stripe.secret' => 'test', 'billing.stripe.webhook' => 'stripe-test', 'billing.stripe.prices.starter' => 'price_test',
            'billing.razorpay.key' => 'test', 'billing.razorpay.secret' => 'test', 'billing.razorpay.webhook' => 'razor-test', 'billing.razorpay.prices.starter' => 'plan_test']);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->post('/onboarding', self::BUSINESS);
        $this->workspace = DB::table('workspaces')->value('id');
    }

    private function stripeCheckout(): object
    {
        Http::fake([
            'api.stripe.com/v1/prices/price_test' => Http::response(['id' => 'price_test', 'active' => true, 'currency' => 'usd', 'unit_amount' => 900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/test']),
            'api.stripe.com/v1/subscriptions/sub_demo' => Http::response(['id' => 'sub_demo', 'cancel_at_period_end' => true]),
        ]);
        $this->post('/billing/checkout', self::STRIPE)->assertRedirect('https://checkout.stripe.com/c/pay/test');

        return DB::table('workspace_subscriptions')->first();
    }

    private function invoice(object $row): array
    {
        return ['id' => 'evt_one', 'created' => now()->timestamp, 'type' => 'invoice.paid', 'data' => ['object' => [
            'id' => 'in_demo', 'amount_paid' => 900, 'currency' => 'usd', 'status' => 'paid',
            'parent' => ['subscription_details' => ['subscription' => 'sub_demo', 'metadata' => ['billing_ref' => $row->reference]]],
            'lines' => ['data' => [['pricing' => ['price_details' => ['price' => 'price_test']], 'period' => ['end' => now()->addMonth()->timestamp]]]],
        ]]];
    }

    private function webhook(array $payload, string $provider = 'stripe', int $age = 0): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $time = now()->timestamp - $age;
        $headers = $provider === 'stripe'
            ? ['HTTP_STRIPE_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', $time.'.'.$body, 'stripe-test')]
            : ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'razor-test')];

        return $this->call('POST', '/webhooks/billing/'.$provider, [], [], [], ['CONTENT_TYPE' => 'application/json'] + $headers, $body);
    }

    public function test_checkout_does_not_grant_access_and_verified_charge_is_idempotent(): void
    {
        $row = $this->stripeCheckout();
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['line_items'][0]['price'] === 'price_test' && $r['subscription_data']['metadata']['billing_ref'] === $row->reference);
        $this->assertNull(Subscriptions::current($this->workspace));
        $this->get('/billing')->assertSee('checkout pending');
        $this->post('/billing/checkout', self::STRIPE)->assertSessionHasErrors('billing');
        $payload = $this->invoice($row);
        $this->postJson('/webhooks/billing/stripe', $payload)->assertStatus(400);
        $this->webhook($payload, 'stripe', 301)->assertStatus(400);
        $wrong = $payload;
        $wrong['data']['object']['lines']['data'][0]['pricing']['price_details']['price'] = 'price_wrong';
        $this->webhook($wrong)->assertStatus(400);
        $this->assertNull(Subscriptions::current($this->workspace));
        $this->webhook($payload)->assertNoContent();
        $this->webhook($payload)->assertNoContent();
        $this->webhook(['id' => 'evt_second'] + $payload)->assertNoContent();
        $this->assertDatabaseCount('workspace_billing_events', 1);
        $this->assertSame('starter', Subscriptions::current($this->workspace)->plan);
        $this->get('/billing')->assertSee('USD 9.00')->assertSee('in_demo');
        $this->post('/billing/cancel', ['confirm' => 1, 'reference' => $row->reference])->assertSessionHasNoErrors();
        $this->assertTrue((bool) Subscriptions::current($this->workspace)->cancel_requested);
        $this->travelTo(now()->addMonth()->addDay());
        $this->assertNull(Subscriptions::current($this->workspace));
    }

    public function test_ended_subscription_cannot_be_revived_by_a_late_event(): void
    {
        $row = $this->stripeCheckout();
        $this->webhook(['id' => 'evt_end', 'created' => now()->timestamp, 'type' => 'customer.subscription.deleted', 'data' => ['object' => ['id' => 'sub_demo', 'metadata' => ['billing_ref' => $row->reference]]]])->assertNoContent();
        $this->webhook($this->invoice($row))->assertNoContent();
        $this->assertNull(Subscriptions::current($this->workspace));
    }

    public function test_razorpay_charge_is_bound_to_the_created_subscription(): void
    {
        Http::fake([
            'api.razorpay.com/v1/plans/plan_test' => Http::response(['id' => 'plan_test', 'period' => 'monthly', 'interval' => 1, 'item' => ['currency' => 'INR', 'amount' => 79900]]),
            'api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_001', 'short_url' => 'https://rzp.io/rzp/demo']),
            'api.razorpay.com/v1/subscriptions/sub_001/cancel' => Http::response(['id' => 'sub_001']),
        ]);
        $this->post('/billing/checkout', ['provider' => 'razorpay', 'plan' => 'starter'])->assertRedirect('https://rzp.io/rzp/demo');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['plan_id'] === 'plan_test' && $r['total_count'] === 120);
        $event = ['event' => 'subscription.charged', 'created_at' => now()->timestamp, 'payload' => [
            'subscription' => ['entity' => ['id' => 'sub_001', 'plan_id' => 'plan_test', 'current_end' => now()->addMonth()->timestamp]],
            'payment' => ['entity' => ['id' => 'pay_demo', 'currency' => 'INR', 'amount' => 79900, 'status' => 'captured']],
        ]];
        $this->postJson('/webhooks/billing/razorpay', $event)->assertStatus(400);
        $this->webhook($event, 'razorpay')->assertNoContent();
        $this->webhook($event, 'razorpay')->assertNoContent();
        $this->assertDatabaseCount('workspace_billing_events', 1);
        $this->get('/billing')->assertSee('INR 799.00');
        $this->post('/billing/cancel', ['confirm' => 1, 'reference' => Subscriptions::current($this->workspace)->reference])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/cancel') && $r['cancel_at_cycle_end'] === true);
    }

    public function test_admin_access_is_explicit_and_billing_is_private(): void
    {
        $row = $this->stripeCheckout();
        $this->webhook($this->invoice($row))->assertNoContent();
        $this->get('/admin')->assertForbidden();
        config(['billing.admins' => [(string) $this->owner->id]]);
        $this->get('/admin')->assertOk()->assertSee('USD 9.00')->assertSee('Blue Studio');
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Second'] + self::BUSINESS);
        $this->get('/admin')->assertForbidden();
        $this->get('/billing')->assertDontSee('in_demo');
        $this->post('/billing/cancel', ['confirm' => 1, 'reference' => $row->reference])->assertNotFound();
        Http::assertSentCount(2);
    }

    public function test_customer_cap_and_atomic_import_are_enforced(): void
    {
        config(['billing.plans.free.customers' => 1]);
        $csv = "customer,email,number,description,issued_on,due_on,amount\nA,a@example.test,INV1,Design,2026-01-01,2026-02-01,10\nB,b@example.test,INV2,Design,2026-01-01,2026-02-01,10\n";
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('billing.csv', $csv)])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('workspace_customers', 0);
        $this->assertDatabaseCount('workspace_invoices', 0);
        $this->post('/customers', ['name' => 'A', 'email' => 'a@example.test'])->assertSessionHasNoErrors();
        $this->post('/customers', ['name' => 'B', 'email' => 'b@example.test'])->assertSessionHasErrors('plan');
        $this->webhook($this->invoice($this->stripeCheckout()))->assertNoContent();
        $this->post('/customers', ['name' => 'B', 'email' => 'b@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workspace_customers', 2);
    }

    public function test_monthly_invoice_and_ai_usage_use_workspace_calendar_and_manual_review_remains_available(): void
    {
        config(['billing.plans.free.invoices' => 1, 'billing.plans.free.ai' => 1, 'services.openai.key' => 'fake']);
        Http::fake(['api.openai.com/*' => Http::response([], 429)]);
        $this->post('/customers', ['name' => 'A', 'email' => 'a@example.test']);
        $bill = ['customer_id' => DB::table('workspace_customers')->value('id'), 'number' => 'A', 'description' => 'Work', 'issued_on' => '2026-01-01', 'due_on' => '2026-02-01', 'amount' => '10'];
        $this->post('/invoices', $bill)->assertSessionHasNoErrors();
        $this->post('/invoices', ['number' => 'B'] + $bill)->assertSessionHasErrors('plan');
        $url = '/invoices/'.DB::table('workspace_invoices')->value('id').'/recovery';
        $draft = ['kind' => 'reminder', 'locale' => 'en'];
        $this->post($url, $draft)->assertSessionHasErrors('assistant');
        $this->post($url, $draft)->assertSessionHasErrors('plan');
        $this->post($url, ['kind' => 'reply', 'body' => 'Checking', 'manual' => 1, 'received_on' => '2026-02-02'])->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        $this->travelTo(Carbon::parse('2026-04-01 04:00 UTC'));
        $this->get('/billing')->assertViewHas('usage', ['customers' => 1, 'invoices' => 0, 'ai' => 0]);
        $this->post('/invoices', ['number' => 'B'] + $bill)->assertSessionHasNoErrors();
        $this->post($url, $draft)->assertSessionHasErrors('assistant');
        Http::assertSentCount(2);
    }

    public function test_renewals_extend_access_only_for_new_paid_periods(): void
    {
        $row = $this->stripeCheckout();
        $event = $this->invoice($row);
        $this->webhook($event)->assertNoContent();
        $this->webhook(['id' => 'evt_failed', 'type' => 'invoice.payment_failed'] + $event)->assertNoContent();
        $this->assertDatabaseHas('workspace_billing_events', ['type' => 'failed', 'amount' => null]);
        $this->assertSame('starter', Subscriptions::current($this->workspace)->plan);
        $this->travelTo(now()->addMonth()->addDay());
        $this->assertNull(Subscriptions::current($this->workspace));
        $next = $this->invoice($row);
        $next['id'] = 'evt_renew';
        $next['data']['object']['id'] = 'in_renew';
        $this->webhook($next)->assertNoContent();
        $until = Subscriptions::current($this->workspace)->paid_until;
        $event['id'] = 'evt_late';
        $event['data']['object']['id'] = 'in_late';
        $this->webhook($event)->assertNoContent();
        $this->assertSame($until, Subscriptions::current($this->workspace)->paid_until);
    }

    public function test_checkout_completion_and_cross_mode_events_cannot_grant_paid_access(): void
    {
        $row = $this->stripeCheckout();
        $this->webhook(['id' => 'evt_checkout', 'created' => now()->timestamp, 'type' => 'checkout.session.completed',
            'data' => ['object' => ['mode' => 'subscription', 'subscription' => 'sub_demo', 'client_reference_id' => $row->reference]]])->assertNoContent();
        $this->assertNull(Subscriptions::current($this->workspace));
        $this->webhook(['livemode' => true] + $this->invoice($row))->assertStatus(400);
        $this->assertNull(Subscriptions::current($this->workspace));
        $this->webhook($this->invoice($row))->assertNoContent();
        $this->assertSame('starter', Subscriptions::current($this->workspace)->plan);
    }

    public function test_disabled_and_rejected_checkout_do_not_grant_or_block_access(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => 'private diagnostic'], 400)]);
        config(['billing.stripe.webhook' => null]);
        $this->post('/billing/checkout', self::STRIPE)->assertSessionHasErrors('billing');
        Http::assertNothingSent();
        config(['billing.stripe.webhook' => 'stripe-test']);
        $this->post('/billing/checkout', self::STRIPE)->assertSessionHasErrors('billing');
        $this->assertNull(Subscriptions::pending($this->workspace));
        $this->assertNull(Subscriptions::current($this->workspace));
        $this->get('/billing')->assertDontSee('private diagnostic');
    }

    public function test_incorrect_catalog_amount_cannot_start_checkout(): void
    {
        Http::fake(['api.stripe.com/v1/prices/price_test' => Http::response(['id' => 'price_test', 'active' => true, 'currency' => 'usd', 'unit_amount' => 1900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]])]);
        $this->post('/billing/checkout', self::STRIPE)->assertSessionHasErrors('billing');
        Http::assertSentCount(1);
        $this->assertNull(Subscriptions::pending($this->workspace));
    }
}
