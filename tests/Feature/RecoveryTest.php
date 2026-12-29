<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'];

    private const REPLY = ['kind' => 'reply', 'body' => 'I will pay USD 30 tomorrow.', 'received_on' => '2025-02-01'];

    private const DRAFT = ['kind' => 'reminder', 'locale' => 'es'];

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['services.openai.key' => null]);
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->post('/customers', ['name' => 'Maple', 'email' => 'private@example.test']);
        $this->post('/invoices', ['customer_id' => DB::table('workspace_customers')->value('id'), 'number' => 'INV-99', 'description' => 'Private work', 'amount' => '100.50', 'issued_on' => '2025-01-01', 'due_on' => '2025-01-15']);
        $this->url = '/invoices/'.DB::table('workspace_invoices')->value('id').'/recovery';
    }

    private function fakeResponse(array $fields): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'usage' => ['total_tokens' => 204],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields)]]]],
        ])]);
    }

    private function latest(): string
    {
        return $this->url.'/'.DB::table('workspace_recovery')->max('id');
    }

    private function pay(): void
    {
        $this->post(str_replace('/recovery', '/payments', $this->url), ['reference' => 'REC-1', 'amount' => '30', 'paid_on' => '2025-02-03'])->assertSessionHasNoErrors();
    }

    public function test_local_dispute_pauses_reminders_until_review_and_resolution(): void
    {
        Http::fake();
        $this->post($this->url, self::DRAFT)->assertSessionHasNoErrors();
        $draft = $this->latest();
        $this->get($this->url)->assertSee('saldo pendiente')->assertSee('USD 100.50');
        $this->post($this->url, ['body' => 'Incorrect amount'] + self::REPLY)->assertSessionHasNoErrors();
        $reply = $this->latest();
        $this->get('/recovery')->assertSee('Possible dispute');
        $this->post($this->url, self::DRAFT)->assertSessionHasErrors('recovery');
        $this->patch($reply, ['action' => 'approve', 'disputed' => '1'])->assertSessionHasNoErrors();
        $this->patch($draft, ['action' => 'approve', 'body' => 'Reminder'])->assertSessionHasErrors('recovery');
        $this->get($this->url)->assertSee('Open dispute');
        $this->patch($reply, ['action' => 'resolve', 'resolution' => 'Charge confirmed'])->assertSessionHasNoErrors();
        $this->patch($draft, ['action' => 'approve', 'body' => 'Reviewed reminder'])->assertSessionHasNoErrors();
        $this->get($this->url)->assertSee('Reviewed reminder');
        $this->assertDatabaseCount('workspace_payments', 0);
        Http::assertNothingSent();
    }

    public function test_structured_reply_needs_confirmation_and_cannot_change_balance(): void
    {
        $this->fakeResponse(['summary' => 'Payment expected tomorrow', 'amount' => '30.00', 'promised_on' => '2025-02-02', 'disputed' => false]);
        $this->post($this->url, self::REPLY)->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => $r['store'] === false && $r['text']['format']['strict'] === true && ! str_contains($r->body(), 'private@example.test') && ! str_contains($r->body(), 'Maple'));
        $this->assertDatabaseHas('workspace_recovery', ['state' => 'pending', 'amount' => 3000, 'tokens' => 204]);
        $this->patch($this->latest(), ['action' => 'approve', 'amount' => '101', 'promised_on' => '2025-02-02'])->assertSessionHasErrors('recovery');
        $this->patch($this->latest(), ['action' => 'approve', 'amount' => '30', 'promised_on' => '2025-02-02'])->assertSessionHasNoErrors();
        $this->patch($this->latest(), ['action' => 'dismiss'])->assertSessionHasErrors('recovery');
        $this->get($this->url)->assertSee('Missed promise')->assertSee('USD 100.50');
        $this->assertDatabaseCount('workspace_payments', 0);
        $this->get('/dashboard')->assertSee('1 missed');
        $this->pay();
        $this->get('/dashboard')->assertDontSee('1 missed');
        $this->get('/recovery')->assertSee('Receipts cover the promise');
    }

    public function test_draft_uses_ledger_figures_and_stale_approval_is_rejected(): void
    {
        $this->fakeResponse(['body' => 'Factura {{invoice}} por {{balance}} con fecha {{due}}.']);
        $this->post($this->url, self::DRAFT)->assertSessionHasNoErrors();
        $this->get($this->url)->assertSee('Factura INV-99 por USD 100.50 con fecha 2025-01-15.');
        $this->pay();
        $this->patch($this->latest(), ['action' => 'approve', 'body' => 'Outdated'])->assertSessionHasErrors('recovery');
        $this->patch($this->latest(), ['action' => 'dismiss'])->assertSessionHasNoErrors();
    }

    public function test_invalid_provider_response_is_rejected_and_manual_review_works(): void
    {
        $this->fakeResponse(['summary' => 'bad', 'amount' => '500', 'promised_on' => '2025-02-02', 'disputed' => false]);
        $this->post($this->url, self::REPLY)->assertSessionHasErrors('assistant');
        $this->assertDatabaseHas('workspace_ai_usage', ['outcome' => 'invalid']);
        $this->assertDatabaseCount('workspace_recovery', 0);
        $this->post($this->url, ['manual' => '1'] + self::REPLY)->assertSessionHasNoErrors();
        Http::assertSentCount(1);
    }

    public function test_ai_dispute_without_promise_can_be_corrected_before_confirmation(): void
    {
        $this->fakeResponse(['summary' => 'Question about price', 'amount' => null, 'promised_on' => null, 'disputed' => true]);
        $this->post($this->url, ['body' => 'Why is the price different?'] + self::REPLY)->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertSee('1 pending');
        $this->post($this->url, self::DRAFT)->assertSessionHasErrors('recovery');
        $this->patch($this->latest(), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->get($this->url)->assertSee('Draft reminder')->assertDontSee('Possible dispute');
        $this->assertDatabaseHas('workspace_recovery', ['state' => 'reviewed', 'disputed' => false]);
        Http::assertSentCount(1);
    }

    public function test_local_templates_cover_all_supported_languages_and_settlement_stops_drafts(): void
    {
        Http::fake();
        foreach (['en', 'es', 'fr', 'de', 'pt-BR', 'hi', 'ar', 'ja'] as $locale) {
            $this->post($this->url, ['locale' => $locale] + self::DRAFT)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('workspace_recovery', ['locale' => $locale, 'source' => 'Local template']);
        }
        $this->post(str_replace('/recovery', '/payments', $this->url), ['reference' => 'FULL', 'amount' => '100.50', 'paid_on' => '2025-02-03'])->assertSessionHasNoErrors();
        $this->post($this->url, self::DRAFT)->assertSessionHasErrors('recovery');
        Http::assertNothingSent();
    }

    public function test_provider_failure_never_exposes_error_payload(): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['*' => Http::response('secret diagnostic', 429)]);
        $this->from($this->url)->post($this->url, self::REPLY)->assertSessionHasErrors('assistant');
        $this->get($this->url)->assertDontSee('secret diagnostic');
        $this->assertDatabaseCount('workspace_recovery', 0);
    }

    public function test_another_owner_cannot_access_a_reply_or_trigger_an_api_call(): void
    {
        $this->post($this->url, self::REPLY);
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        Http::fake();
        config(['services.openai.key' => 'test-only']);
        $this->get('/recovery')->assertDontSee(self::REPLY['body']);
        $this->get($this->url)->assertNotFound();
        $this->post($this->url, self::DRAFT)->assertNotFound();
        $this->patch($this->latest(), ['action' => 'dismiss'])->assertNotFound();
        Http::assertNothingSent();
    }
}
