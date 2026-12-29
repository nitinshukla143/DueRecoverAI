<?php

namespace Tests\Feature;

use App\Jobs\PlaceVoiceCall;
use App\Models\User;
use App\Services\VoiceAgent;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private int $invoice;

    private int $customer;

    private string $phone = '+12025550142';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setTime(10, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $row = DB::table('workspace_invoices')->where('number', 'DR-105')->first();
        $this->invoice = $row->id;
        $this->customer = $row->customer_id;
        DB::table('workspace_customers')->where('id', $this->customer)->update(['phone' => $this->phone]);
        config(['services.voice' => ['workspace' => $row->workspace_id, 'sid' => 'AC'.str_repeat('1', 32), 'from' => '+12025550111', 'token' => 'test-only'], 'app.url' => 'https://example.test', 'services.openai.key' => null]);
    }

    private function sendAction(string $action, array $values = []): TestResponse
    {
        return $this->post("/voice/invoices/$this->invoice", $values + ['action' => $action, 'phone' => $this->phone, 'evidence' => 'fixture', 'verified' => 1, 'language' => 'es-ES', 'start' => now()->addMinutes(10)->format('Y-m-d\TH:i'), 'mode' => 'live', 'confirm' => 1]);
    }

    private function schedule(bool $live = true): int
    {
        $this->sendAction('grant')->assertSessionHasNoErrors();
        $this->sendAction('schedule', ['mode' => $live ? 'live' : 'practice'])->assertSessionHasNoErrors();

        return DB::table('voice_calls')->value('id');
    }

    private function dial(): int
    {
        $id = $this->schedule();
        $this->travel(10)->minutes();
        PlaceVoiceCall::dispatchSync($id);

        return $id;
    }

    public function test_live_call_uses_one_voice_credit_even_when_job_repeats(): void
    {
        config(['billing.credits.enabled' => true]);
        DB::table('credit_wallets')->insert(['workspace_id' => DB::table('workspaces')->value('id'), 'channel' => 'voice', 'balance' => 1]);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201)]);
        $id = $this->dial();
        PlaceVoiceCall::dispatchSync($id);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('credit_wallets', ['balance' => 0]);
        $this->assertDatabaseHas('credit_usage', ['source_id' => $id, 'status' => 'used']);
    }

    private function voiceCallback(int $id, string $step, array $fields = []): TestResponse
    {
        $fields += ['AccountSid' => config('services.voice.sid'), 'CallSid' => 'CA'.str_repeat('2', 32), 'Empty' => ''];
        ksort($fields);
        $payload = VoiceAgent::url($id, $step);
        foreach ($fields as $key => $value) {
            $payload .= $key.$value;
        }

        return $this->post("/webhooks/voice/$id/$step", $fields, ['X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $payload, 'test-only', true))]);
    }

    public function test_practice_stays_offline_and_cannot_create_real_promises(): void
    {
        Http::fake();
        $this->get("/voice?invoice=$this->invoice")->assertOk()->assertSee('Record voice permission');
        $this->sendAction('schedule')->assertSessionHasErrors('start');
        $id = $this->schedule(false);
        $this->get("/voice?invoice=$this->invoice")->assertOk()->assertSee('Practice now');
        $url = "/voice/calls/$id";
        $this->post($url, ['action' => 'practice'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'simulate', 'text' => 'Pagaré 50 el '.today()->addWeek()->toDateString(), 'accepted' => 1])->assertSessionHasNoErrors();
        $this->get('/voice')->assertOk()->assertSee('USD 50.00')->assertSee('Unconfirmed');
        $this->post($url, ['action' => 'review'])->assertConflict();
        $this->post($url, ['action' => 'close', 'note' => 'Test complete'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('voice_calls', ['id' => $id, 'state' => 'closed', 'transcript' => null]);
        Http::assertNothingSent();
    }

    public function test_live_callback_needs_keypad_consent_and_is_idempotent(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201)]);
        $id = $this->dial();
        PlaceVoiceCall::dispatchSync($id);
        Http::assertSentCount(1);
        $this->post("/webhooks/voice/$id/answer")->assertForbidden();
        $this->voiceCallback($id, 'answer')->assertOk()->assertSee('Llamada automática')->assertDontSee('DR-105');
        $this->voiceCallback($id, 'speech', ['SpeechResult' => 'early'])->assertOk();
        $this->assertDatabaseHas('voice_calls', ['state' => 'dialing', 'transcript' => null]);
        $this->voiceCallback($id, 'choice', ['Digits' => '1'])->assertOk()->assertSee('input="speech"', false);
        $date = today()->addWeek()->toDateString();
        $this->voiceCallback($id, 'speech', ['SpeechResult' => "  Pagaré 50 USD el $date "])->assertOk();
        $this->voiceCallback($id, 'speech', ['SpeechResult' => 'altered'])->assertOk();
        $this->voiceCallback($id, 'status')->assertOk();
        $this->get('/dashboard')->assertSee('Voice calls awaiting human review');
        $this->post("/voice/calls/$id", ['action' => 'review'])->assertRedirectToRoute('recovery.invoice', $this->invoice);
        $this->assertDatabaseHas('workspace_recovery', ['invoice_id' => $this->invoice, 'state' => 'pending', 'amount' => 5000, 'promised_on' => $date, 'balance' => 75000]);
        $this->post("/voice/calls/$id", ['action' => 'review'])->assertConflict();
        $this->assertSame(40000, (int) DB::table('workspace_payments')->where('invoice_id', $this->invoice)->sum('amount'));
    }

    public function test_ai_extraction_is_owner_initiated_and_respects_privacy(): void
    {
        config(['services.openai.key' => 'fixture']);
        $date = today()->addWeek()->toDateString();
        $fields = ['summary' => 'Partial payment', 'amount' => '30.00', 'promised_on' => $date, 'disputed' => false];
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201), 'api.openai.com/*' => Http::response(['status' => 'completed', 'usage' => ['total_tokens' => 100], 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields)]]]]])]);
        $id = $this->dial();
        $this->voiceCallback($id, 'choice', ['Digits' => '1']);
        $this->voiceCallback($id, 'speech', ['SpeechResult' => 'I will pay thirty dollars next week']);
        $url = "/voice/calls/$id";
        $this->post($url, ['action' => 'ai'])->assertSessionHasErrors('share');
        DB::table('workspaces')->update(['private_ai' => true]);
        $this->post($url, ['action' => 'ai', 'share' => 1])->assertForbidden();
        Http::assertSentCount(1);
        DB::table('workspaces')->update(['private_ai' => false]);
        $this->post($url, ['action' => 'ai', 'share' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_recovery', ['invoice_id' => $this->invoice, 'state' => 'pending', 'amount' => 3000]);
    }

    public function test_keypad_opt_out_revokes_permission(): void
    {
        Http::fake(['*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201)]);
        $id = $this->dial();
        $this->voiceCallback($id, 'choice', ['Digits' => '9'])->assertOk();
        $this->assertDatabaseHas('workspace_customers', ['id' => $this->customer, 'voice_opt_in' => false]);
        $this->assertDatabaseHas('voice_calls', ['state' => 'stopped']);
        $this->assertDatabaseHas('consent_events', ['channel' => 'voice', 'granted' => false]);
    }

    public function test_human_request_escalates_without_transcription(): void
    {
        Http::fake(['*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201)]);
        $id = $this->dial();
        $this->voiceCallback($id, 'choice', ['Digits' => '2'])->assertOk();
        $this->get('/voice?review=1')->assertOk()->assertSee('Human callback requested');
        $this->assertDatabaseHas('voice_calls', ['state' => 'escalated', 'transcript' => null, 'accepted_at' => null]);
    }

    public function test_payment_before_dispatch_blocks_call(): void
    {
        Http::fake();
        $id = $this->schedule();
        $this->post("/invoices/$this->invoice/payments", ['paid_on' => today()->toDateString(), 'amount' => '1', 'reference' => 'new receipt'])->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        PlaceVoiceCall::dispatchSync($id);
        $this->assertDatabaseHas('voice_calls', ['state' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_number_change_revokes_permission_and_cancels(): void
    {
        $this->schedule();
        $this->put("/customers/$this->customer", ['name' => 'Juniper', 'email' => 'accounts0@example.test', 'phone' => '+12025550143'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_customers', ['id' => $this->customer, 'voice_opt_in' => false]);
        $this->assertDatabaseHas('voice_calls', ['state' => 'cancelled']);
    }

    public function test_other_owner_cannot_read_or_cancel_calls(): void
    {
        $id = $this->schedule();
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->get("/voice?invoice=$this->invoice")->assertNotFound();
        $this->post("/voice/calls/$id", ['action' => 'cancel'])->assertNotFound();
        $this->sendAction('withdraw')->assertNotFound();
    }

    public function test_portal_withdrawal_stops_pending_call(): void
    {
        Http::fake();
        $id = $this->schedule();
        $this->post("/invoices/$this->invoice/portal")->assertSessionHasNoErrors();
        $link = session('portal_link_'.$this->invoice);
        auth()->logout();
        $this->flushSession();
        $this->post("$link/unsubscribe", ['channel' => 'voice'])->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        PlaceVoiceCall::dispatchSync($id);
        $this->assertDatabaseHas('voice_calls', ['id' => $id, 'state' => 'cancelled']);
        $this->assertDatabaseHas('workspace_customers', ['id' => $this->customer, 'voice_opt_in' => false]);
        Http::assertNothingSent();
    }

    public function test_stale_jobs_and_unconfirmed_live_calls_do_not_dial(): void
    {
        Http::fake();
        $this->sendAction('grant')->assertSessionHasNoErrors();
        $this->sendAction('schedule', ['confirm' => 0])->assertSessionHasErrors('confirm');
        $this->sendAction('schedule', ['start' => today()->setTime(19, 0)->format('Y-m-d\TH:i')])->assertSessionHasErrors('start');
        $this->sendAction('schedule')->assertSessionHasNoErrors();
        $this->sendAction('schedule')->assertSessionHasErrors('start');
        $this->travel(16)->minutes();
        PlaceVoiceCall::dispatchSync(DB::table('voice_calls')->value('id'));
        $this->assertDatabaseHas('voice_calls', ['state' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_provider_failure_is_escalated_without_redial(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $id = $this->dial();
        PlaceVoiceCall::dispatchSync($id);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('voice_calls', ['state' => 'escalated', 'sid' => null]);
    }

    public function test_spoken_opt_out_takes_priority_over_a_payment_statement(): void
    {
        Http::fake(['*' => Http::response(['sid' => 'CA'.str_repeat('2', 32)], 201)]);
        $id = $this->dial();
        $this->voiceCallback($id, 'choice', ['Digits' => '1'])->assertOk();
        $this->voiceCallback($id, 'speech', ['SpeechResult' => 'No me llamen. Pagaré mañana.'])->assertOk()->assertSee('desactivado');
        $this->assertDatabaseHas('voice_calls', ['state' => 'stopped', 'transcript' => null]);
        $this->assertDatabaseHas('workspace_customers', ['id' => $this->customer, 'voice_opt_in' => false]);
    }
}
