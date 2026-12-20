<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecurringPaymentTest extends TestCase
{
    use RefreshDatabase;

    private int $home;

    private string $link;

    private array $terms = ['action' => 'enroll', 'confirm' => 1, 'amount' => 10000, 'currency' => 'USD', 'day' => 10, 'terms' => 0];

    private array $states = [];

    private string $reference = '';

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
        $this->link = $this->portal(DB::table('agency_cycles')->value('invoice_id'));
    }

    private function portal(int $invoice): string
    {
        $this->post("/invoices/$invoice/portal")->assertSessionHasNoErrors();

        return session('portal_link_'.$invoice);
    }

    private function stripe(string $type, array $object, string $id = 'evt_1'): TestResponse
    {
        $body = json_encode(['id' => $id, 'type' => $type, 'livemode' => false, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $stamp = now()->timestamp;

        return $this->call('POST', '/webhooks/agency/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$stamp,v1=".hash_hmac('sha256', $stamp.'.'.$body, 'stripe-test')], $body);
    }

    private function fakeStripe(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/customers')) {
                return Http::response(['id' => 'cus_test']);
            }
            if (str_ends_with($request->url(), '/checkout/sessions')) {
                return Http::response(['url' => 'https://checkout.stripe.com/c/pay/setup', 'customer' => 'cus_test']);
            }
            $creation = str_ends_with($request->url(), '/payment_intents');
            if ($creation) {
                $this->reference = $request['metadata']['charge'];
            }
            $state = $creation ? 'requires_payment_method' : array_shift($this->states);
            if ($state === 'unknown') {
                return Http::response([], 503);
            }
            $data = ['id' => 'pi_example', 'customer' => 'cus_test', 'amount' => 10000, 'currency' => 'usd', 'livemode' => false, 'metadata' => ['charge' => $this->reference], 'status' => $state, 'payment_method' => 'pm_test', 'amount_received' => 10000];
            if (str_starts_with((string) $state, 'decline')) {
                $data['status'] = 'requires_payment_method';
                $data['latest_charge'] = 'ch_'.$state;
                $data['last_payment_error'] = ['decline_code' => $state === 'decline_hard' ? 'lost_card' : 'insufficient_funds'];

                return Http::response(['error' => ['payment_intent' => $data]], 402);
            }

            return Http::response($data);
        });
    }

    private function setupObject(): array
    {
        return ['id' => 'seti_example', 'customer' => 'cus_test', 'usage' => 'off_session', 'status' => 'succeeded', 'payment_method' => 'pm_test', 'metadata' => ['agreement' => DB::table('payment_mandates')->value('reference')]];
    }

    private function enroll(): void
    {
        $this->fakeStripe();
        $this->post($this->link.'/mandate', $this->terms)->assertRedirect('https://checkout.stripe.com/c/pay/setup');
        $this->assertDatabaseHas('payment_mandates', ['state' => 'pending']);
        $this->stripe('setup_intent.succeeded', $this->setupObject())->assertNoContent();
        $this->assertDatabaseHas('payment_mandates', ['state' => 'active']);
        $this->assertDatabaseCount('recurring_charges', 0);
    }

    private function nextInvoice(): int
    {
        $this->travelTo(now()->addMonth());
        $this->artisan('agency:rebill')->assertSuccessful();
        $this->assertDatabaseCount('recurring_charges', 1);

        return DB::table('recurring_charges')->value('invoice_id');
    }

    public function test_consent_and_signed_setup_are_required(): void
    {
        $this->fakeStripe();
        $this->get($this->link)->assertOk()->assertSee('Set up with Stripe');
        $this->post($this->link.'/mandate', ['confirm' => 0] + $this->terms)->assertSessionHasErrors('confirm');
        $this->post($this->link.'/mandate', ['amount' => 2] + $this->terms)->assertConflict();
        Http::assertNothingSent();
        $this->post($this->link.'/mandate', $this->terms)->assertRedirect();
        $this->postJson('/webhooks/agency/stripe', [])->assertStatus(400);
        $this->stripe('setup_intent.succeeded', ['customer' => 'cus_wrong'] + $this->setupObject())->assertStatus(400);
        $this->assertDatabaseHas('payment_mandates', ['state' => 'pending']);
        $this->post($this->link.'/mandate', ['action' => 'stop', 'confirm' => 1])->assertRedirect();
        $this->stripe('setup_intent.succeeded', $this->setupObject())->assertNoContent();
        $this->assertDatabaseHas('payment_mandates', ['state' => 'revoked']);
    }

    public function test_confirmed_success_posts_once_and_replayed_events_cannot_duplicate_it(): void
    {
        $this->enroll();
        $id = $this->nextInvoice();
        $this->states = ['processing', 'succeeded'];
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseMissing('workspace_payments', ['invoice_id' => $id]);
        $this->post("/invoices/$id/payments", ['amount' => '1', 'paid_on' => today()->toDateString(), 'reference' => 'late'])->assertSessionHasErrors('amount');
        for ($i = 0; $i < 2; $i++) {
            $this->stripe('payment_intent.succeeded', ['id' => 'pi_example'], 'evt_paid')->assertNoContent();
        }
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertSame(1, DB::table('workspace_payments')->where('invoice_id', $id)->count());
        $this->assertDatabaseHas('recurring_charges', ['state' => 'paid', 'attempts' => 1]);
        $this->get('/agency/recurring')->assertOk()->assertSee('Paid');
        $this->get('/payment-review')->assertOk()->assertSee('pi_example');
        Http::assertSentCount(5);
    }

    public function test_only_insufficient_funds_retries_after_24_and_72_hours_on_same_intent(): void
    {
        $this->enroll();
        $id = $this->nextInvoice();
        $this->states = ['decline1', 'decline2', 'decline3'];
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'retry', 'attempts' => 1]);
        $this->travel(23)->hours();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['attempts' => 1]);
        $this->travel(1)->hours();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'retry', 'attempts' => 2, 'next_at' => now()->addHours(72)->toDateTimeString()]);
        $this->travel(72)->hours();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'failed', 'attempts' => 3]);
        $this->assertDatabaseMissing('workspace_payments', ['invoice_id' => $id]);
        Http::assertSentCount(6);
    }

    public function test_revoking_stops_scheduled_retry(): void
    {
        $this->enroll();
        $id = $this->nextInvoice();
        $this->states = ['decline1'];
        $this->artisan('agency:collect')->assertSuccessful();
        $this->post($this->portal($id).'/mandate', ['action' => 'stop', 'confirm' => 1])->assertRedirect();
        $this->travel(24)->hours();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'cancelled']);
        Http::assertSentCount(4);
    }

    public function test_hard_decline_does_not_retry(): void
    {
        $this->enroll();
        $this->nextInvoice();
        $this->states = ['decline_hard'];
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'failed', 'next_at' => null]);
    }

    public function test_an_uncertain_charge_is_polled_without_another_confirmation(): void
    {
        $this->enroll();
        $this->nextInvoice();
        $this->states = ['unknown', 'succeeded'];
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'unknown']);
        $this->travel(16)->minutes();
        $this->artisan('agency:collect --reconcile')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'paid', 'attempts' => 1]);
        Http::assertSentCount(5);
    }

    public function test_partial_receipt_blocks_full_automatic_charge(): void
    {
        $this->enroll();
        $id = $this->nextInvoice();
        $this->post("/invoices/$id/payments", ['amount' => '5', 'paid_on' => today()->toDateString(), 'reference' => 'partial'])->assertSessionHasNoErrors();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'cancelled']);
        Http::assertSentCount(2);
    }

    public function test_payout_webhook_verifies_provider_status_and_deduplicates(): void
    {
        config(['billing.payouts' => ['home' => $this->home, 'key' => 'test', 'secret' => 'fixture', 'account' => 'example', 'funds' => 'COVE:fa_demo', 'webhook' => 'razor-test']]);
        $cycle = DB::table('agency_cycles')->first();
        DB::table('workspace_invoices')->where('id', $cycle->invoice_id)->update(['currency' => 'INR']);
        $id = DB::table('agency_payouts')->insertGetId(['home_id' => $this->home, 'cycle_id' => $cycle->id, 'approved_by' => auth()->id(), 'reference' => fake()->uuid(), 'amount' => 500, 'method' => 'razorpayx', 'destination' => 'fa_demo', 'state' => 'unknown']);
        $row = DB::table('agency_payouts')->find($id);
        $entity = ['reference_id' => $row->reference, 'id' => 'pout_demo'];
        Http::fake(['api.razorpay.com/*' => Http::response($entity + ['amount' => 500, 'currency' => 'INR', 'status' => 'processed', 'fund_account_id' => 'fa_demo'])]);
        $body = json_encode(['event' => 'payout.processed', 'payload' => ['payout' => ['entity' => $entity]]], JSON_THROW_ON_ERROR);
        $this->postJson('/webhooks/agency/razorpayx', [])->assertStatus(400);
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/webhooks/agency/razorpayx', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'razor-test')], $body)->assertNoContent();
        }
        Http::assertSentCount(1);
        $this->assertDatabaseHas('agency_payouts', ['id' => $id, 'state' => 'paid', 'provider_id' => 'pout_demo']);
    }

    public function test_a_paused_agreement_revokes_authority_and_cancels_a_due_charge(): void
    {
        $this->enroll();
        $this->nextInvoice();
        $contract = DB::table('agency_contracts')->value('id');
        $this->post('/agency/revenue/contracts/'.$contract, ['action' => 'pause'])->assertSessionHasNoErrors();
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('payment_mandates', ['state' => 'revoked']);
        $this->assertDatabaseHas('recurring_charges', ['state' => 'cancelled']);
        Http::assertSentCount(2);
    }

    public function test_other_owners_cannot_view_or_revoke_authority(): void
    {
        $this->enroll();
        $this->nextInvoice();
        $id = DB::table('payment_mandates')->value('id');
        $charge = DB::table('recurring_charges')->value('id');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/agency/recurring')->assertOk()->assertSee('No mandates yet.');
        $this->delete('/agency/mandates/'.$id, ['confirm' => 1])->assertNotFound();
        $this->post('/agency/charges/'.$charge)->assertNotFound();
        $this->assertDatabaseHas('payment_mandates', ['state' => 'active']);
        Http::assertSentCount(2);
    }

    public function test_disputes_stop_automatic_debits(): void
    {
        $this->enroll();
        $invoice = $this->nextInvoice();
        DB::table('workspace_recovery')->insert(['invoice_id' => $invoice, 'kind' => 'reply', 'state' => 'pending', 'body' => 'dispute', 'balance' => 10000, 'source' => 'test', 'disputed' => true]);
        $this->artisan('agency:collect')->assertSuccessful();
        $this->assertDatabaseHas('recurring_charges', ['state' => 'cancelled']);
        Http::assertSentCount(2);
    }
}
