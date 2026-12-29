<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FollowUps;
use App\Services\Inbox;
use Carbon\CarbonImmutable;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegionalTest extends TestCase
{
    use RefreshDatabase;

    private int $workspace;

    private int $customer;

    private int $invoice;

    private string $email = 'accounts0@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->workspace = DB::table('workspaces')->value('id');
        $this->customer = DB::table('workspace_customers')->where('email', $this->email)->value('id');
        $this->invoice = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
    }

    private function bill(string $number, string $amount): array
    {
        return ['customer_id' => $this->customer, 'number' => $number, 'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(30)->toDateString(), 'description' => 'Design', 'amount' => $amount];
    }

    public function test_tax_rounding_and_gross_balance(): void
    {
        $this->post('/invoices', $this->bill('GST1', '100.05') + ['tax_type' => 'GST', 'tax_rate' => '18', 'tax_id' => 'TEST123'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'GST1', 'tax_amount' => 1801, 'total' => 11806]);
        $id = DB::table('workspace_invoices')->where('number', 'GST1')->value('id');
        $this->get("/invoices/$id")->assertOk()->assertSee('TEST123')->assertSee('118.06');
        $this->get("/invoices/$id/edit")->assertOk()->assertSee('100.05');
        $this->get("/invoices/$id/pdf")->assertOk();
        $this->post('/invoices', $this->bill('VAT1', '120') + ['tax_type' => 'VAT', 'tax_rate' => '20', 'tax_mode' => 'inclusive'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'VAT1', 'tax_amount' => 2000, 'total' => 12000]);
        $this->post('/invoices', $this->bill('BAD', '1') + ['tax_type' => 'VAT', 'tax_rate' => '100.01'])->assertSessionHasErrors('tax_rate');
    }

    public function test_dated_foreign_estimates_leave_original_currency_intact(): void
    {
        $this->post('/invoices', $this->bill('JPY1', '101') + ['currency' => 'JPY', 'tax_type' => 'GST', 'tax_rate' => '10'])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertOk()->assertSee('Add exchange rate');
        foreach ([0 => '0.0067', 1 => '0.005'] as $days => $rate) {
            $this->post('/regional/rates', ['currency' => 'JPY', 'rate' => $rate, 'effective_on' => today()->subDays($days)->toDateString()])->assertSessionHasNoErrors();
        }
        $this->post('/regional/rates', ['currency' => 'JPY', 'rate' => '0', 'effective_on' => today()->addDay()->toDateString()])->assertSessionHasErrors(['rate', 'effective_on']);
        $this->get('/dashboard')->assertOk()->assertSee('≈ USD 0.74');
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'JPY1', 'total' => 111, 'currency' => 'JPY']);
    }

    public function test_workspace_language_and_direction(): void
    {
        DB::table('workspaces')->update(['locale' => 'es']);
        $this->get('/dashboard')->assertOk()->assertSee('Resumen')->assertSee('Clientes')->assertSee('6.600,00');
        $this->get('/invoices/create')->assertOk()->assertSee('Guardar factura');
        DB::table('workspaces')->update(['locale' => 'ar']);
        $this->get('/regional')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_consent_export_and_provider_blocks_are_scoped(): void
    {
        $this->get("/regional?customer=$this->customer")->assertOk();
        $url = "/regional/$this->customer";
        $data = ['address' => $this->email, 'channel' => 'email', 'evidence' => 'ticket 123', 'decision' => 'grant'];
        $this->post("$url/consent", $data)->assertSessionHasNoErrors();
        $this->get("$url/export")->assertOk()->assertJsonPath('contact.email_opt_in', true)->assertJsonCount(1, 'consent_history');
        Inbox::suppress($this->workspace, 'email', $this->email, 'Spam complaint');
        $this->post("$url/consent", ['decision' => 'withdraw'] + $data)->assertSessionHasNoErrors();
        $this->post("$url/consent", $data)->assertSessionHasErrors('channel');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->get("$url/export")->assertNotFound();
        $this->post("$url/consent", $data)->assertNotFound();
    }

    public function test_portal_unsubscribe_uses_bound_recipient(): void
    {
        $this->post("/invoices/$this->invoice/portal")->assertSessionHasNoErrors();
        $link = session('portal_link_'.$this->invoice);
        auth()->logout();
        $this->flushSession();
        $this->post("$link/unsubscribe", ['channel' => 'email', 'address' => 'other@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_contact_blocks', ['recipient' => $this->email]);
    }

    public function test_local_processing_and_strict_email(): void
    {
        Http::fake();
        config(['services.openai.key' => 'fixture']);
        $this->post('/regional/privacy', ['private_ai' => 1, 'strict_email' => 1])->assertSessionHasNoErrors();
        $this->post("/negotiations/$this->invoice", ['action' => 'suggest', 'previous' => 0])->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $entry = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $this->invoice, 'kind' => 'reminder', 'body' => 'Please pay', 'state' => 'approved', 'balance' => 75000, 'source' => 'Fixture']);
        $service = app(FollowUps::class);
        $this->assertStringContainsString('consent', $service->blocked($service->context($entry, $this->workspace), 'email', today()->toDateString()));
    }

    public function test_redaction_keeps_unread_messages(): void
    {
        app(Inbox::class)->receive($this->workspace, 'email', 'fake-event', 'unknown@example.test', 'Sensitive', CarbonImmutable::now('UTC')->subDays(45), 'Hello');
        $data = ['days' => 30, 'confirm' => 1];
        $this->post('/regional/redact', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_inbox', ['body' => 'Sensitive']);
        DB::table('workspace_inbox')->where('body', 'Sensitive')->update(['read_at' => now()]);
        $this->post('/regional/redact', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_inbox', ['body' => '[Redacted]']);
    }
}
