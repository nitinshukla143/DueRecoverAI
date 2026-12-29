<?php

namespace Tests\Feature;

use App\Jobs\DeliverReminder;
use App\Models\User;
use App\Services\FollowUps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'];

    private const CONTACT = ['name' => 'Maple', 'email' => 'maple@example.test', 'phone' => '+12025550123'];

    private string $url;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-03-06 15:00 UTC'));
        Http::preventStrayRequests();
        config(['services.openai.key' => null, 'services.reminders.email' => false, 'services.reminders.whatsapp' => false,
            'services.reminders.phone_id' => '123', 'services.reminders.token' => 'test-only', 'services.reminders.version' => 'v27.0']);
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->post('/customers', self::CONTACT + ['whatsapp_opt_in' => '1']);
        $this->post('/invoices', ['customer_id' => DB::table('workspace_customers')->value('id'), 'number' => 'INV-99', 'description' => 'Design', 'amount' => '100.50', 'issued_on' => '2025-01-01', 'due_on' => '2025-01-15']);
        $this->invoice = DB::table('workspace_invoices')->value('id');
        $this->post("/invoices/$this->invoice/recovery", ['kind' => 'reminder', 'locale' => 'en']);
        $entry = DB::table('workspace_recovery')->value('id');
        $this->patch("/invoices/$this->invoice/recovery/$entry", ['action' => 'approve', 'body' => 'Approved email & details']);
        $this->url = "/communications/schedule/$entry";
    }

    private function plan(string $channel = 'email'): array
    {
        $response = $this->get($this->url)->assertOk();

        return ['signature' => $response->viewData('options')[$channel]['signature'], 'channel' => $channel, 'authorize' => '1', 'count' => 1, 'interval' => 1, 'timezone' => 'America/New_York', 'start' => '2026-03-07T09:00'];
    }

    private function deliver(): void
    {
        $this->travelTo(Carbon::parse('2026-03-07 14:01 UTC'));
        $job = new DeliverReminder(DB::table('workspace_communications')->value('id'));
        $job->handle(app(FollowUps::class));
        $job->handle(app(FollowUps::class));
    }

    public function test_dst_and_queue_due_time_and_simulation(): void
    {
        Queue::fake();
        Mail::fake();
        $plan = ['count' => 3] + $this->plan();
        $this->post($this->url, ['start' => '2026-03-08T02:30'] + $plan)->assertSessionHasErrors('start');
        $this->post($this->url, ['start' => '2026-11-01T01:30'] + $plan)->assertSessionHasErrors('start');
        $this->post($this->url, $plan)->assertSessionHasNoErrors();
        $this->post($this->url, $plan)->assertSessionHasErrors('channel');
        $this->assertDatabaseCount('workspace_communications', 3);
        $this->assertDatabaseHas('workspace_communications', ['step' => 1, 'scheduled_at' => '2026-03-07 14:00:00']);
        $this->assertDatabaseHas('workspace_communications', ['step' => 2, 'scheduled_at' => '2026-03-08 13:00:00']);
        $this->artisan('reminders:dispatch')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->travelTo(Carbon::parse('2026-03-07 14:01 UTC'));
        $this->artisan('reminders:dispatch')->assertSuccessful();
        Queue::assertPushed(DeliverReminder::class, 1);
        $this->deliver();
        $this->get('/communications')->assertSee('Simulated')->assertSee('Approved email &amp; details', false);
        Mail::assertNothingSent();
    }

    public function test_authorization_and_recipient_are_bound_to_the_preview(): void
    {
        $plan = $this->plan();
        $this->post($this->url, ['authorize' => 0] + $plan)->assertSessionHasErrors('authorize');
        $this->post($this->url, ['channel' => 'whatsapp'] + $plan)->assertSessionHasErrors('channel');
        config(['services.reminders.email' => true]);
        $this->post($this->url, $plan)->assertSessionHasErrors('channel');
        $this->assertDatabaseCount('workspace_communications', 0);
    }

    public function test_smtp_mailable_uses_approved_text_exactly_once(): void
    {
        config(['services.reminders.email' => true, 'mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'array']]);
        $this->post($this->url, $this->plan())->assertSessionHasNoErrors();
        $this->deliver();
        $messages = Mail::mailer('smtp')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages->first()->getOriginalMessage();
        $this->assertSame('maple@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('Approved email & details', trim($email->getTextBody()));
        $this->assertDatabaseHas('workspace_communications', ['status' => 'accepted']);
    }

    public function test_enabling_metering_does_not_charge_previously_authorized_dates(): void
    {
        config(['services.reminders.whatsapp' => true]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.before']]])]);
        $this->post($this->url, $this->plan('whatsapp'))->assertSessionHasNoErrors();
        config(['billing.credits.enabled' => true]);
        $this->deliver();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('credit_usage', 0);
    }

    public function test_missing_whatsapp_credit_prevents_dispatch(): void
    {
        config(['billing.credits.enabled' => true, 'services.reminders.whatsapp' => true]);
        Http::fake();
        $this->post($this->url, $this->plan('whatsapp'))->assertSessionHasNoErrors();
        $this->deliver();
        Http::assertNothingSent();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'skipped']);
    }

    public function test_rejected_message_restores_one_credit(): void
    {
        config(['billing.credits.enabled' => true, 'services.reminders.whatsapp' => true]);
        DB::table('credit_wallets')->insert(['workspace_id' => DB::table('workspaces')->value('id'), 'channel' => 'whatsapp', 'balance' => 1]);
        Http::fake(['*' => Http::response([], 400)]);
        $this->post($this->url, $this->plan('whatsapp'))->assertSessionHasNoErrors();
        $this->deliver();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('credit_usage', ['status' => 'released']);
        $this->assertDatabaseHas('credit_wallets', ['balance' => 1]);
    }

    public function test_uncertain_credit_can_only_be_reviewed_once_by_admin(): void
    {
        config(['billing.credits.enabled' => true, 'services.reminders.whatsapp' => true, 'billing.admins' => []]);
        DB::table('credit_wallets')->insert(['workspace_id' => DB::table('workspaces')->value('id'), 'channel' => 'whatsapp', 'balance' => 1]);
        Http::fake(['*' => Http::response([], 503)]);
        $this->post($this->url, $this->plan('whatsapp'));
        $this->deliver();
        $this->assertDatabaseHas('credit_usage', ['status' => 'held']);
        $this->assertDatabaseHas('credit_wallets', ['balance' => 0]);
        $url = '/admin/credits/'.DB::table('credit_usage')->value('id');
        $data = ['confirm' => 1, 'decision' => 'released'];
        $this->post($url, $data)->assertForbidden();
        config(['billing.admins' => [(string) auth()->id()]]);
        $this->post($url, $data)->assertNotFound();
        $this->travel(11)->minutes();
        $this->post($url, $data)->assertRedirect();
        $this->post($url, $data)->assertNotFound();
        $this->assertDatabaseHas('credit_wallets', ['balance' => 1]);
    }

    public function test_whatsapp_template_is_sent_once_and_retains_provider_reference(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.example']]])]);
        config(['services.reminders.whatsapp' => true]);
        $this->post($this->url, $this->plan('whatsapp'))->assertSessionHasNoErrors();
        $this->deliver();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v27.0/123/messages' && $r['to'] === '12025550123' && array_column($r['template']['components'][0]['parameters'], 'text') === ['INV-99', 'USD 100.50', '2025-01-15']);
        $this->assertDatabaseHas('workspace_communications', ['status' => 'accepted', 'provider_id' => 'wamid.example']);
    }

    public function test_uncertain_provider_result_is_not_replayed(): void
    {
        Http::fake(['*' => Http::response('private error', 503)]);
        config(['services.reminders.whatsapp' => true]);
        $this->post($this->url, $this->plan('whatsapp'));
        $this->deliver();
        Http::assertSentCount(1);
        $this->get('/communications')->assertSee('Unknown')->assertDontSee('private error');
    }

    public function test_revoking_contact_consent_stops_delivery(): void
    {
        Http::fake();
        config(['services.reminders.whatsapp' => true]);
        $this->post($this->url, $this->plan('whatsapp'));
        $this->put('/customers/'.DB::table('workspace_customers')->value('id'), self::CONTACT);
        $this->deliver();
        Http::assertNothingSent();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'skipped']);
    }

    public function test_receipt_cancels_all_remaining_dates(): void
    {
        $this->post($this->url, ['count' => 3] + $this->plan())->assertSessionHasNoErrors();
        $this->post("/invoices/$this->invoice/payments", ['amount' => '100.50', 'paid_on' => '2026-03-06', 'reference' => 'R-01'])->assertSessionHasNoErrors();
        $this->deliver();
        $this->assertSame(3, DB::table('workspace_communications')->where('status', 'cancelled')->count());
    }

    public function test_new_dispute_stops_a_queued_reminder(): void
    {
        $this->post($this->url, $this->plan());
        $this->post("/invoices/$this->invoice/recovery", ['kind' => 'reply', 'body' => 'Incorrect charge', 'received_on' => '2026-03-06']);
        $this->deliver();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'skipped', 'reason' => 'Unresolved dispute']);
    }

    public function test_promise_blocks_the_due_step_and_later_dates_can_proceed(): void
    {
        $this->post($this->url, ['count' => 2] + $this->plan());
        $url = "/invoices/$this->invoice/recovery";
        $this->post($url, ['kind' => 'reply', 'body' => 'Pay tomorrow', 'received_on' => '2026-03-06']);
        $this->patch($url.'/'.DB::table('workspace_recovery')->max('id'), ['action' => 'approve', 'amount' => '30', 'promised_on' => '2026-03-07']);
        $this->deliver();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'skipped', 'reason' => 'Payment promise still active']);
        $this->travelTo(Carbon::parse('2026-03-08 13:05 UTC'));
        (new DeliverReminder(DB::table('workspace_communications')->max('id')))->handle(app(FollowUps::class));
        $this->assertDatabaseHas('workspace_communications', ['step' => 2, 'status' => 'simulated']);
    }

    public function test_partial_payment_invalidates_queued_amount_and_old_approval(): void
    {
        $plan = $this->plan();
        $this->post($this->url, $plan);
        $this->post("/invoices/$this->invoice/payments", ['amount' => '10', 'paid_on' => '2026-03-06', 'reference' => 'R-02'])->assertSessionHasNoErrors();
        $this->deliver();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'cancelled', 'reason' => 'Balance changed. Approve a new draft.']);
        $this->post($this->url, ['start' => '2026-03-08T09:00'] + $this->plan('whatsapp'))->assertSessionHasErrors('channel');
    }

    public function test_other_owner_cannot_see_or_cancel_a_schedule(): void
    {
        $plan = $this->plan();
        $this->post($this->url, $plan);
        $id = DB::table('workspace_communications')->value('id');
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->get('/communications')->assertDontSee('maple@example.test');
        $this->get($this->url)->assertNotFound();
        $this->post($this->url, $plan)->assertNotFound();
        $this->delete("/communications/$id")->assertNotFound();
    }
}
