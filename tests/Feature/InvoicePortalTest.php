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

class InvoicePortalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $id;

    private string $link;

    private string $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->owner = User::firstOrFail();
        $this->id = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
        $this->invoice = '/invoices/'.$this->id;
        config(['collections.workspace_id' => DB::table('workspaces')->value('id'),
            'collections.stripe' => ['secret' => 'sk_test_fixture', 'webhook' => 'stripe-fixture'],
            'collections.razorpay' => ['key' => 'rzp_test_fixture', 'secret' => 'fixture', 'webhook' => 'razorpay-fixture', 'account' => 'acc_fixture']]);
        $this->link = $this->issue();
        auth()->logout();
    }

    private function issue(): string
    {
        $this->actingAs($this->owner)->post($this->invoice.'/portal')->assertSessionHas('portal_link_'.$this->id);

        return session('portal_link_'.$this->id);
    }

    private function provider(): void
    {
        Http::fake(function (Request $request) {
            $ref = DB::table('invoice_checkouts')->latest('id')->value('reference');
            if ($request->url() === 'https://api.stripe.com/v1/checkout/sessions') {
                $this->assertSame($ref, $request['client_reference_id']);
                $this->assertSame('payment', $request['mode']);
                $this->assertStringNotContainsString($this->link, $request->body());

                return Http::response(['id' => 'cs_'.str_replace('-', '', $ref), 'url' => 'https://checkout.stripe.com/c/pay/example', 'client_reference_id' => $ref, 'amount_total' => (int) $request['line_items'][0]['price_data']['unit_amount'], 'currency' => 'usd']);
            }
            $this->assertSame('https://api.razorpay.com/v1/payment_links', $request->url());
            $this->assertFalse($request['accept_partial']);
            $this->assertSame($ref, $request['reference_id']);

            return Http::response(['id' => 'plink_Example', 'short_url' => 'https://rzp.io/i/example', 'amount' => $request['amount'], 'currency' => 'INR', 'reference_id' => $ref]);
        });
    }

    private function notify(array $event, string $provider = 'stripe', int $age = 0): TestResponse
    {
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $t = now()->timestamp - $age;
        $header = $provider === 'stripe' ? ['HTTP_STRIPE_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', "$t.$raw", 'stripe-fixture')] :
            ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, 'razorpay-fixture')];

        return $this->call('POST', '/webhooks/invoices/'.$provider, [], [], [], $header + ['CONTENT_TYPE' => 'application/json'], $raw);
    }

    private function stripe(): array
    {
        $order = DB::table('invoice_checkouts')->latest('id')->first();

        return ['livemode' => false, 'type' => 'checkout.session.completed', 'created' => now()->timestamp, 'data' => ['object' => [
            'mode' => 'payment', 'payment_status' => 'paid', 'id' => $order->provider_id, 'client_reference_id' => $order->reference,
            'amount_total' => $order->amount, 'currency' => 'usd', 'payment_intent' => 'pi_'.$order->id]]];
    }

    public function test_customer_registration_skips_business_setup_and_requires_matching_verification(): void
    {
        $this->get('/my-invoices')->assertRedirectToRoute('login');
        $this->get('/register?customer=1')->assertSee('Use the email address on your invoice');
        $this->post('/register', ['customer' => 1, 'email' => 'accounts0@example.test', 'name' => 'Buyer', 'password' => 'example-password', 'password_confirmation' => 'example-password'])->assertRedirectToRoute('customer.index');
        $this->get('/my-invoices')->assertSee('Verify your billing email');
        $this->post('/my-invoices', ['invoice_link' => $this->link])->assertForbidden();
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/my-invoices', ['invoice_link' => $this->link])->assertSessionHasErrors('invoice_link')->assertSessionMissing('_old_input.invoice_link');
        $this->assertDatabaseCount('customer_invoice_links', 0);
    }

    public function test_account_shows_only_linked_invoices_and_uses_existing_receipt_and_dispute_paths(): void
    {
        $buyer = User::factory()->create(['email' => 'accounts0@example.test']);
        $this->flushSession();
        $this->actingAs($buyer)->post('/my-invoices', ['invoice_link' => $this->link])->assertRedirectToRoute('customer.index');
        $path = '/my-invoices/'.$this->id;
        $this->get('/my-invoices')->assertOk()->assertSee('DR-105')->assertDontSee('DR-104')->assertSee('750.00')->assertSee('400.00')->assertDontSee($this->link);
        $this->get('/my-invoices/statement')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($path)->assertOk()->assertSee($path.'/plan')->assertDontSee($this->link);
        $receipt = DB::table('workspace_payments')->where('invoice_id', $this->id)->value('id');
        $this->get($path.'/receipts/'.$receipt)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($path.'/receipts/99999')->assertNotFound();
        $this->post($path.'/reply', ['kind' => 'dispute', 'body' => 'Review the quantity'])->assertRedirect($path);
        $this->get('/my-invoices')->assertSee('Dispute · pending')->assertSee('750.00');
        $this->post($path.'/unsubscribe', ['channel' => 'email'])->assertRedirect($path);
        $this->assertDatabaseHas('workspace_contact_blocks', ['recipient' => $buyer->email]);
        $this->flushSession();
        $this->actingAs(User::factory()->create())->get($path)->assertNotFound();
        $this->get('/my-invoices/statement')->assertNotFound();
        $this->post($path.'/reply', ['kind' => 'dispute', 'body' => 'Wrong account'])->assertNotFound();
        $this->flushSession();
        $this->actingAs($buyer)->delete($path)->assertRedirectToRoute('customer.index');
        $this->get($path)->assertNotFound();
        $this->get($this->link)->assertOk();
    }

    public function test_customer_can_request_installments_without_creating_a_receipt(): void
    {
        $this->flushSession();
        $buyer = User::factory()->create(['email' => 'accounts0@example.test']);
        $this->actingAs($buyer)->post('/my-invoices', ['invoice_link' => $this->link])->assertSessionHasNoErrors();
        $path = '/my-invoices/'.$this->id;
        $this->post($path.'/plan', ['action' => 'request', 'previous' => 0, 'parts' => 2, 'cadence' => 'monthly', 'first_due' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors()->assertRedirect($path);
        $this->assertDatabaseHas('payment_plans', ['invoice_id' => $this->id, 'state' => 'requested', 'parts' => 2]);
        $this->assertSame(1, DB::table('workspace_payments')->where('invoice_id', $this->id)->count());
    }

    public function test_saved_invoice_access_ends_on_reissue_change_of_billing_email_or_expiry(): void
    {
        $buyer = User::factory()->create(['email' => 'accounts0@example.test']);
        $this->flushSession();
        $this->actingAs($buyer)->post('/my-invoices', ['invoice_link' => $this->link])->assertSessionHasNoErrors();
        $this->flushSession();
        $url = $this->issue();
        $this->flushSession();
        $this->actingAs($buyer)->get('/my-invoices/'.$this->id)->assertNotFound();
        $this->post('/my-invoices', ['invoice_link' => $url])->assertSessionHasNoErrors();
        $this->get('/my-invoices/'.$this->id)->assertOk();
        DB::table('workspace_customers')->where('email', $buyer->email)->update(['email' => 'changed@example.test']);
        $this->get('/my-invoices')->assertDontSee('DR-105');
        DB::table('workspace_customers')->where('email', 'changed@example.test')->update(['email' => $buyer->email]);
        $this->travel(15)->days();
        $this->get('/my-invoices/'.$this->id)->assertNotFound();
        $this->get('/my-invoices/statement')->assertNotFound();
    }

    public function test_guest_can_only_read_the_shared_invoice_until_rotated_revoked_or_expired(): void
    {
        $this->get($this->link)->assertOk()->assertSee('DR-105')->assertSee('USD 750.00')->assertDontSee('DR-106')
            ->assertDontSee('Receipt-5')->assertDontSee('accounts0@example.test')->assertDontSee('Pay with Razorpay');
        $this->get($this->link.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->flushSession();
        $receipt = DB::table('workspace_payments')->where('invoice_id', $this->id)->value('id');
        $other = DB::table('workspace_payments')->where('invoice_id', '!=', $this->id)->value('id');
        $this->get($this->link.'/receipts/'.$receipt)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($this->link.'/receipts/'.$other)->assertNotFound();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en']);
        $this->post($this->invoice.'/portal')->assertNotFound();
        $this->delete($this->invoice.'/portal')->assertNotFound();
        $this->flushSession();
        $new = $this->issue();
        $this->get($this->link)->assertNotFound();
        $this->delete($this->invoice.'/portal')->assertRedirect();
        $this->get($new)->assertNotFound();
        $last = $this->issue();
        $this->travel(15)->days();
        $this->get($last)->assertNotFound();
        $this->post($last.'/checkout', ['amount' => '1', 'provider' => 'stripe'])->assertNotFound();
    }

    public function test_partial_and_final_stripe_events_reconcile_once_and_never_affect_billing(): void
    {
        $this->provider();
        $draft = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $this->id, 'kind' => 'reminder', 'body' => 'Please pay', 'state' => 'approved', 'balance' => 75000, 'source' => 'Fixture']);
        DB::table('workspace_communications')->insert(['recovery_id' => $draft, 'authorized_by' => $this->owner->id, 'channel' => 'email', 'live' => false, 'recipient' => 'client@example.test', 'body' => 'Please pay', 'timezone' => 'UTC', 'scheduled_at' => now()->addDay(), 'step' => 1]);
        $data = ['provider' => 'stripe', 'amount' => '250.25'];
        $this->post($this->link.'/checkout', $data)->assertRedirect('https://checkout.stripe.com/c/pay/example');
        $this->post($this->link.'/checkout', $data)->assertStatus(303);
        Http::assertSentCount(1);
        $this->post($this->link.'/checkout', ['amount' => '10'] + $data)->assertSessionHasErrors('amount');
        $this->get('/payment-return?paid=true')->assertOk();
        $this->assertDatabaseCount('workspace_payments', 5);
        $event = $this->stripe();
        $this->notify($event)->assertNoContent();
        $this->notify($event)->assertNoContent();
        $this->assertDatabaseCount('workspace_payments', 6);
        $this->assertDatabaseHas('workspace_communications', ['recovery_id' => $draft, 'status' => 'cancelled']);
        $this->get($this->link)->assertSee('USD 499.75');
        $this->post($this->link.'/checkout', ['amount' => '499.75'] + $data)->assertStatus(303);
        $this->notify($this->stripe())->assertNoContent();
        $this->get($this->link)->assertSee('Paid in full')->assertDontSee('Pay with Stripe');
        $this->post($this->link.'/checkout', $data)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('workspace_payments', 7);
        $this->assertDatabaseCount('workspace_billing_events', 0);
        $this->actingAs($this->owner)->get('/dashboard')->assertSee('USD 2,675.00');
    }

    public function test_unpaid_stale_invalid_and_mismatched_events_cannot_post_receipts(): void
    {
        $this->provider();
        $this->post($this->link.'/checkout', ['provider' => 'stripe', 'amount' => '1.20'])->assertStatus(303);
        $event = $this->stripe();
        $this->postJson('/webhooks/invoices/stripe', $event)->assertBadRequest();
        $this->notify($event, 'stripe', 301)->assertBadRequest();
        $this->notify(['livemode' => true] + $event)->assertBadRequest();
        foreach (['id' => 'cs_other', 'currency' => 'eur', 'amount_total' => 121] as $field => $value) {
            $bad = $event;
            $bad['data']['object'][$field] = $value;
            $this->notify($bad)->assertBadRequest();
        }
        $event['data']['object']['payment_status'] = 'unpaid';
        $this->notify($event)->assertNoContent();
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_razorpay_requires_a_matched_captured_inr_payment(): void
    {
        $this->provider();
        DB::table('workspace_invoices')->where('id', $this->id)->update(['currency' => 'INR']);
        $this->post($this->link.'/checkout', ['amount' => '125.50', 'provider' => 'razorpay'])->assertRedirect('https://rzp.io/i/example');
        $order = DB::table('invoice_checkouts')->first();
        $event = ['event' => 'payment_link.paid', 'account_id' => 'acc_fixture', 'created_at' => now()->timestamp, 'payload' => [
            'payment_link' => ['entity' => ['id' => 'plink_Example', 'reference_id' => $order->reference, 'status' => 'paid', 'amount_paid' => 12550, 'amount' => 12550, 'currency' => 'INR']],
            'payment' => ['entity' => ['id' => 'pay_Example', 'status' => 'captured', 'captured' => false, 'amount' => 12550, 'currency' => 'INR']]]];
        $this->notify($event, 'razorpay')->assertBadRequest();
        $event['payload']['payment']['entity']['captured'] = true;
        $this->notify(['account_id' => 'acc_wrong'] + $event, 'razorpay')->assertBadRequest();
        $this->notify($event, 'razorpay')->assertNoContent();
        $this->notify($event, 'razorpay')->assertNoContent();
        $this->assertDatabaseCount('workspace_payments', 6);
        $this->get($this->link)->assertSee('INR 624.50');
    }

    public function test_conflicting_late_payment_is_visible_for_review_even_after_revocation(): void
    {
        $this->provider();
        $this->post($this->link.'/checkout', ['amount' => '750', 'provider' => 'stripe'])->assertStatus(303);
        $this->actingAs($this->owner)->delete($this->invoice.'/portal');
        $this->post($this->invoice.'/payments', ['amount' => '200', 'reference' => 'Bank-1', 'paid_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->notify($this->stripe())->assertNoContent();
        $this->assertDatabaseHas('invoice_checkouts', ['status' => 'review']);
        $this->get($this->invoice)->assertSee('Review required')->assertSee('USD 550.00');
        $this->assertDatabaseCount('workspace_payments', 6);
    }

    public function test_invalid_amounts_and_unmapped_workspaces_never_open_checkout(): void
    {
        Http::fake();
        foreach (['0', '-1', '750.01', '7.999'] as $amount) {
            $this->post($this->link.'/checkout', compact('amount') + ['provider' => 'stripe'])->assertSessionHasErrors('amount');
        }
        $this->post($this->link.'/checkout', ['amount' => '10', 'provider' => 'simulation'])->assertSessionHasErrors('provider');
        $this->assertDatabaseCount('workspace_payments', 5);
        config(['collections.workspace_id' => 9999]);
        $this->get($this->link)->assertSee('Online payment is unavailable');
        $this->post($this->link.'/checkout', ['amount' => '100', 'provider' => 'stripe'])->assertSessionHasErrors('provider');
        Http::assertNothingSent();
    }

    public function test_promises_and_disputes_enter_the_existing_review_flow(): void
    {
        $this->post($this->link.'/reply', ['kind' => 'promise', 'amount' => '25.50', 'promised_on' => today()->addDays(3)->toDateString(), 'body' => 'Friday'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_recovery', ['invoice_id' => $this->id, 'state' => 'pending', 'amount' => 2550]);
        $this->post($this->link.'/reply', ['kind' => 'dispute', 'body' => 'Incorrect item'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get($this->invoice.'/recovery')->assertSee('Reminders paused')->assertSee('Incorrect item');
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_uncertain_checkout_is_not_repeated_and_can_reconcile_after_a_timeout(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $input = ['provider' => 'stripe', 'amount' => '12.25'];
        $this->post($this->link.'/checkout', $input)->assertSessionHasErrors('provider');
        $this->post($this->link.'/checkout', $input)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('invoice_checkouts', 1);
        $this->assertDatabaseHas('invoice_checkouts', ['status' => 'unknown']);
        $event = $this->stripe();
        $event['data']['object']['id'] = 'cs_late';
        $this->notify($event)->assertNoContent();
        $this->get($this->link)->assertSee('USD 737.75');
    }

    public function test_malformed_checkout_destination_is_never_followed(): void
    {
        Http::fake(['*' => Http::response(['id' => 'cs_fake', 'url' => 'https://example.test/'])]);
        $this->post($this->link.'/checkout', ['provider' => 'stripe', 'amount' => '10'])->assertSessionHasErrors('provider');
        $this->assertDatabaseHas('invoice_checkouts', ['status' => 'unknown', 'checkout_url' => null]);
    }

    public function test_an_invoice_edit_revokes_an_existing_portal(): void
    {
        $invoice = DB::table('workspace_invoices')->where('number', 'DR-109')->first();
        $this->id = $invoice->id;
        $this->invoice = '/invoices/'.$invoice->id;
        $link = $this->issue();
        $this->put($this->invoice, ['customer_id' => $invoice->customer_id, 'number' => 'DR-109', 'description' => 'Edit', 'amount' => '250', 'issued_on' => $invoice->issued_on, 'due_on' => $invoice->due_on])->assertSessionHasNoErrors();
        $this->get($link)->assertNotFound();
    }
}
