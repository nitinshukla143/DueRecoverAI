<?php

namespace Tests\Feature;

use App\Jobs\DeliverReminder;
use App\Models\User;
use App\Services\FollowUps;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    private int $workspace;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->workspace = DB::table('workspaces')->value('id');
        $this->invoice = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
        DB::table('workspace_customers')->where('email', 'accounts0@example.test')->update(['phone' => '+12025550123', 'whatsapp_opt_in' => true]);
        config(['services.inbox' => ['workspace' => $this->workspace, 'username' => 'inbox', 'password' => 'fixture', 'address' => 'replies@example.test', 'server' => '23', 'verify_token' => 'verify', 'app_secret' => 'fixture', 'postmark' => false], 'services.reminders.phone_id' => '123', 'services.openai.key' => null, 'services.reminders.email' => false]);
    }

    private function email(array $payload): TestResponse
    {
        return $this->withBasicAuth('inbox', 'fixture')->postJson('/webhooks/inbox/email', $payload + ['OriginalRecipient' => 'replies@example.test', 'FromFull' => ['Email' => 'accounts0@example.test'], 'MessageID' => (string) Str::uuid()]);
    }

    private function whatsapp(array $value): TestResponse
    {
        $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => $value + ['metadata' => ['phone_number_id' => '123']]]]]]], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/inbox/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'fixture')], $raw);
    }

    private function schedule(string $channel = 'email'): int
    {
        $entry = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $this->invoice, 'kind' => 'reminder', 'source' => 'fixture', 'body' => 'Reminder', 'balance' => 75000, 'locale' => 'en', 'state' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $service = app(FollowUps::class);

        return DB::table('workspace_communications')->insertGetId($service->snapshot($service->context($entry, $this->workspace), $channel) + ['recovery_id' => $entry, 'authorized_by' => auth()->id(), 'timezone' => 'UTC', 'scheduled_at' => now(), 'step' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_email_verification_matching_and_replay(): void
    {
        $this->postJson('/webhooks/inbox/email')->assertForbidden();
        $this->email(['OriginalRecipient' => 'unknown@example.test'])->assertForbidden();
        $payload = ['MessageID' => 'mail1', 'Subject' => 'Re: DR-105', 'StrippedTextReply' => 'Already paid <script>alert(1)</script>', 'TextBody' => 'Wrong charge'];
        $this->email($payload)->assertOk();
        $this->email($payload)->assertOk();
        $this->assertDatabaseCount('workspace_inbox', 1);
        $this->assertDatabaseHas('workspace_inbox', ['invoice_id' => $this->invoice, 'category' => 'paid']);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->get('/inbox?invoice='.$this->invoice)->assertOk()->assertSee('Payment claim')->assertSee($payload['StrippedTextReply']);
        $this->email(['FromFull' => ['Email' => 'accounts3@example.test'], 'TextBody' => 'I will pay tomorrow'])->assertOk();
        $this->assertDatabaseHas('workspace_inbox', ['match_reason' => 'Only open invoice', 'category' => 'promise']);
        $this->email(['TextBody' => 'DR-105 and DR-109?'])->assertOk();
        $this->assertDatabaseHas('workspace_inbox', ['invoice_id' => null, 'category' => 'question']);
    }

    public function test_conflicting_reference_and_email_opt_out_are_not_attached(): void
    {
        $this->email(['TextBody' => 'DR-105 or DR-999?'])->assertOk();
        $this->assertDatabaseHas('workspace_inbox', ['match_reason' => 'Check references', 'invoice_id' => null]);
        $id = $this->schedule();
        $this->email(['TextBody' => 'Hi, please unsubscribe me'])->assertOk();
        $this->assertDatabaseHas('workspace_communications', ['id' => $id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('workspace_inbox', ['category' => 'opt_out', 'invoice_id' => null]);
        $this->get('/inbox?filter=blocked')->assertOk()->assertSee('Delivery blocked');
    }

    public function test_owner_review_is_scoped(): void
    {
        $this->post('/inbox', ['channel' => 'email', 'reference' => Str::uuid()->toString(), 'sender' => 'unknown@example.test', 'body' => 'DR-105 incorrect'])->assertSessionHasNoErrors();
        $id = DB::table('workspace_inbox')->whereNull('invoice_id')->value('id');
        $this->get('/inbox?filter=unmatched')->assertSee('Unknown sender');
        $this->patch("/inbox/$id", ['action' => 'link', 'number' => 'DR-105'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_recovery', ['invoice_id' => $this->invoice, 'state' => 'pending', 'disputed' => true]);
        $this->get('/inbox?filter=unread')->assertDontSee('unknown@example.test');
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->get('/inbox')->assertOk()->assertDontSee('unknown@example.test');
        $this->patch("/inbox/$id", ['action' => 'block'])->assertNotFound();
        $this->get('/inbox?invoice='.$this->invoice)->assertNotFound();
    }

    public function test_signed_thread_delivery_order_and_stop(): void
    {
        $this->get('/webhooks/inbox/whatsapp?hub.mode=subscribe&hub.challenge=999&hub.verify_token=verify')->assertContent('999');
        $this->postJson('/webhooks/inbox/whatsapp')->assertForbidden();
        $id = $this->schedule('whatsapp');
        DB::table('workspace_communications')->where('id', $id)->update(['provider_id' => 'sent1', 'live' => true, 'status' => 'accepted']);
        $message = ['from' => '12025550123', 'id' => 'reply1', 'context' => ['id' => 'sent1'], 'text' => ['body' => 'Need more time']];
        $this->whatsapp(['metadata' => ['phone_number_id' => '999'], 'messages' => [$message]])->assertOk();
        $this->assertDatabaseCount('workspace_inbox', 0);
        $this->whatsapp(['messages' => [$message]])->assertOk();
        $this->assertDatabaseHas('workspace_inbox', ['invoice_id' => $this->invoice, 'match_reason' => 'Reply thread', 'category' => 'extension']);
        foreach (['read', 'delivered', 'sent'] as $status) {
            $this->whatsapp(['statuses' => [['status' => $status, 'id' => 'sent1', 'recipient_id' => '12025550123']]])->assertOk();
        }
        $this->assertDatabaseHas('workspace_communications', ['id' => $id, 'delivery_status' => 'read', 'status' => 'accepted']);
        $pending = $this->schedule('whatsapp');
        $this->whatsapp(['messages' => [['from' => '12025550123', 'id' => 'reply2', 'text' => ['body' => 'STOP']]]])->assertOk();
        $this->assertDatabaseHas('workspace_communications', ['id' => $pending, 'status' => 'cancelled']);
        $this->assertDatabaseHas('workspace_customers', ['phone' => '+12025550123', 'whatsapp_opt_in' => false]);
        $this->assertDatabaseCount('workspace_contact_blocks', 1);
    }

    public function test_postmark_delivery_and_worker_suppression(): void
    {
        config(['services.reminders.email' => true, 'services.inbox.postmark' => true, 'services.postmark.key' => 'fixture', 'mail.from.address' => 'from@example.test']);
        Http::fake(['https://api.postmarkapp.com/email' => Http::response(['ErrorCode' => 0, 'MessageID' => 'pm1'])]);
        $id = $this->schedule();
        (new DeliverReminder($id))->handle(app(FollowUps::class));
        $this->assertDatabaseHas('workspace_communications', ['id' => $id, 'provider_id' => 'pm1', 'status' => 'accepted']);
        $event = ['RecordType' => 'Delivery', 'ServerID' => 23, 'MessageID' => 'pm1', 'Recipient' => 'accounts0@example.test', 'DeliveredAt' => now()->toIso8601String()];
        $this->email(['ServerID' => 24] + $event)->assertForbidden();
        $this->email(['Recipient' => 'unknown@example.test'] + $event)->assertOk();
        $this->assertDatabaseHas('workspace_communications', ['id' => $id, 'delivery_status' => null]);
        $this->email($event)->assertOk();
        $this->assertDatabaseHas('workspace_communications', ['id' => $id, 'delivery_status' => 'delivered']);
        $this->email(['RecordType' => 'SubscriptionChange', 'SuppressSending' => true] + $event)->assertOk();
        $late = $this->schedule();
        (new DeliverReminder($late))->handle(app(FollowUps::class));
        $this->assertDatabaseHas('workspace_communications', ['id' => $late, 'status' => 'skipped', 'reason' => 'Recipient opted out']);
        Http::assertSentCount(1);
    }

    public function test_ai_is_explicit_and_can_flag_pending_disputes(): void
    {
        config(['services.openai.key' => 'fixture']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"category":"dispute"}']]]]])]);
        $this->email(['TextBody' => 'Please check the rate DR-105'])->assertOk();
        Http::assertNothingSent();
        $row = DB::table('workspace_inbox')->first();
        $this->post("/inbox/$row->id/classify")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_inbox', ['source' => 'OpenAI', 'category' => 'dispute']);
        $this->assertDatabaseHas('workspace_recovery', ['id' => $row->recovery_id, 'disputed' => true, 'state' => 'pending']);
        $this->assertDatabaseCount('workspace_payments', 5);
    }
}
