<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private function business(?string $provider = null): void
    {
        $this->travelTo(now()->setDate(2026, 12, 19));
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        if ($provider) {
            config(['accounting.workspace' => DB::table('workspaces')->value('id'), "accounting.$provider" => ['account' => '123', 'client' => 'fixture', 'secret' => 'test', 'refresh' => 'initial', 'sandbox' => true, 'region' => 'com']]);
        }
    }

    private function token(): array
    {
        return ['access_token' => 'access', 'refresh_token' => 'replacement'];
    }

    public function test_quickbooks_pulls_allocated_payment_and_rotates_token_across_scheduler_runs(): void
    {
        $this->business('quickbooks');
        $bill = ['Id' => '71', 'DocNumber' => 'QB-71', 'BillEmail' => ['Address' => 'sales@example.test'], 'CustomerRef' => ['name' => 'Studio', 'value' => '5'], 'CurrencyRef' => ['value' => 'USD'], 'TxnDate' => '2026-01-01', 'DueDate' => '2026-02-10', 'TotalAmt' => 900, 'Balance' => 650, 'LinkedTxn' => [['TxnType' => 'Payment', 'TxnId' => '89']]];
        Http::fake([
            'https://oauth.platform.intuit.com/*' => Http::response($this->token()),
            'https://sandbox-quickbooks.api.intuit.com/v3/company/123/query*' => Http::response(['QueryResponse' => ['Invoice' => [$bill]]]),
            'https://sandbox-quickbooks.api.intuit.com/v3/company/123/payment/89' => Http::response(['Payment' => ['Id' => '89', 'TxnDate' => '2026-01-22', 'CustomerRef' => ['value' => '5'], 'TotalAmt' => 250, 'Line' => [['Amount' => 250, 'LinkedTxn' => [['TxnType' => 'Invoice', 'TxnId' => '71']]]]]]),
        ]);
        $this->post('/accounting/quickbooks')->assertRedirect('/accounting');
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'QB-71', 'total' => 90000]);
        $this->assertDatabaseHas('workspace_payments', ['amount' => 25000, 'paid_on' => '2026-01-22']);
        $this->assertSame('replacement', Crypt::decryptString(DB::table('accounting_sources')->value('refresh')));
        $this->artisan('accounting:sync')->assertSuccessful();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['refresh_token'] === 'replacement');
        $this->assertDatabaseCount('workspace_payments', 6);
        $this->assertDatabaseHas('accounting_runs', ['invoices' => 0, 'receipts' => 0, 'issues' => '[]']);
        $this->get('/accounting')->assertOk()->assertSee('QuickBooks Online')->assertDontSee('replacement');
    }

    public function test_xero_imports_authorised_receivables_and_flags_unexplained_credits(): void
    {
        $this->business('xero');
        $row = ['InvoiceID' => 'aa', 'InvoiceNumber' => 'XR-1', 'Type' => 'ACCREC', 'Status' => 'PAID', 'DateString' => '2026-02-01T00:00:00', 'DueDateString' => '2026-02-28', 'CurrencyCode' => 'USD', 'Total' => 110.25, 'AmountDue' => 0, 'Contact' => ['Name' => 'North Pier', 'ContactID' => 'c1'], 'Payments' => [['PaymentID' => 'p1']]];
        Http::fake([
            'https://identity.xero.com/*' => Http::response($this->token()),
            'https://api.xero.com/api.xro/2.0/Invoices*' => Http::response(['Invoices' => [$row, ['InvoiceID' => 'bb', 'InvoiceNumber' => 'XR-2', 'Payments' => []] + $row, ['Type' => 'ACCPAY']]]),
            'https://api.xero.com/api.xro/2.0/Contacts/c1' => Http::response(['Contacts' => [['EmailAddress' => 'accounts1@example.test']]]),
            'https://api.xero.com/api.xro/2.0/Payments/p1' => Http::response(['Payments' => [['PaymentID' => 'p1', 'Status' => 'AUTHORISED', 'PaymentType' => 'ACCRECPAYMENT', 'Invoice' => ['InvoiceID' => 'aa'], 'Amount' => 110.25, 'Date' => '/Date(1770681600000+0000)/']]]),
        ]);
        $this->post('/accounting/xero')->assertRedirect();
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Xero-tenant-id', '123') && $request->hasHeader('Authorization', 'Bearer access'));
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'XR-1']);
        $this->assertDatabaseHas('workspace_payments', ['amount' => 11025]);
        $this->assertDatabaseMissing('workspace_invoices', ['number' => 'XR-2']);
        $this->get('/accounting')->assertSee('Check payment allocations');
    }

    public function test_zoho_pages_resume_after_provider_failure_and_import_only_once(): void
    {
        $this->business('zoho');
        $row = ['invoice_id' => '11', 'invoice_number' => 'ZH-1', 'customer_name' => 'North Pier', 'email' => 'accounts1@example.test', 'date' => '2026-02-02', 'due_date' => '2026-03-01', 'status' => 'partially_paid', 'total' => 400, 'balance' => 300, 'currency_code' => 'USD'];
        Http::fake([
            'https://accounts.zoho.com/*' => Http::response($this->token()),
            'https://www.zohoapis.com/books/v3/invoices/11/payments*' => Http::response(['payments' => [['payment_id' => '12', 'invoice_id' => '11', 'amount' => 100, 'date' => '2026-02-15']]]),
            'https://www.zohoapis.com/books/v3/invoices?*' => Http::sequence()->push(['invoices' => [$row], 'page_context' => ['has_more_page' => true]])->push(['message' => 'secret-response'], 429)->push(['invoices' => []]),
        ]);
        $this->artisan('accounting:sync')->assertSuccessful();
        $this->assertDatabaseHas('accounting_sources', ['page' => 2]);
        $this->assertDatabaseHas('workspace_payments', ['amount' => 10000, 'paid_on' => '2026-02-15']);
        $this->artisan('accounting:sync')->assertFailed();
        $this->assertDatabaseHas('accounting_sources', ['page' => 2]);
        $this->get('/accounting')->assertSee('Page interrupted')->assertDontSee('secret-response');
        $this->artisan('accounting:sync')->assertSuccessful();
        $this->assertDatabaseHas('accounting_sources', ['page' => 1]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Zoho-oauthtoken access') && $request['organization_id'] === '123' && (int) ($request['page'] ?? 0) === 2);
    }

    private function upload(string $xml): void
    {
        $this->post('/accounting/tally', ['file' => UploadedFile::fake()->createWithContent('sales.xml', $xml), 'terms' => 30, 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect('/accounting');
    }

    public function test_tally_replays_and_changed_allocations_do_not_create_duplicate_receipts(): void
    {
        $this->business();
        $xml = file_get_contents(base_path('docs/tally-example.xml'));
        $this->upload($xml);
        $this->upload($xml);
        $this->assertDatabaseCount('accounting_links', 1);
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'TL-501', 'total' => 80000, 'due_on' => '2026-02-09']);
        $id = DB::table('accounting_links')->value('invoice_id');
        $this->assertDatabaseHas('workspace_payments', ['invoice_id' => $id, 'amount' => 25000]);
        $this->upload(str_replace('250.00', '300.00', $xml));
        $this->get('/accounting')->assertSee('changed payment needs review');
        $this->assertDatabaseCount('workspace_payments', 6);
        $this->get("/invoices/$id")->assertSee('Accounting linked')->assertSee('550.00');
        $this->put("/invoices/$id", [])->assertSessionHasErrors('invoice');
        Http::assertNothingSent();
    }

    public function test_tally_rejects_entity_declarations_and_mismatched_receipts(): void
    {
        $this->business();
        $xml = file_get_contents(base_path('docs/tally-example.xml'));
        foreach (['<!DOCTYPE ENVELOPE>'.$xml, str_replace('<AMOUNT>250.00</AMOUNT>'."\n".'          <BILL', '<AMOUNT>100.00</AMOUNT><BILL', $xml), str_replace('Agst Ref', 'On Account', $xml)] as $bad) {
            $this->post('/accounting/tally', ['file' => UploadedFile::fake()->createWithContent('bad.xml', $bad), 'terms' => 30, 'confirm' => 1])->assertSessionHasErrors('file');
        }
        $this->assertDatabaseCount('accounting_runs', 0);
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_linked_invoices_refresh_until_activity_and_manual_receipts_are_not_counted_twice(): void
    {
        $this->business();
        $full = file_get_contents(base_path('docs/tally-example.xml'));
        $sales = explode('<TALLYMESSAGE>', $full);
        $only = $sales[0].'<TALLYMESSAGE>'.$sales[1].'</REQUESTDATA></IMPORTDATA></BODY></ENVELOPE>';
        $this->upload(str_replace('800.00', '750.00', $only));
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'TL-501', 'total' => 75000]);
        $this->upload($only);
        $this->assertDatabaseHas('workspace_invoices', ['number' => 'TL-501', 'total' => 80000]);
        $id = DB::table('accounting_links')->value('invoice_id');
        $payment = ['paid_on' => '2026-01-15', 'amount' => '250'];
        $this->post("/invoices/$id/payments", ['reference' => 'acct-claimed'] + $payment)->assertSessionHasErrors('reference');
        $this->post("/invoices/$id/payments", ['reference' => 'Manual'] + $payment)->assertSessionHasNoErrors();
        $this->upload($full);
        $this->get('/accounting')->assertSee('Local receipt');
        $this->assertDatabaseCount('workspace_payments', 6);
    }

    public function test_unresolved_online_checkout_holds_external_receipts_until_review(): void
    {
        $this->business();
        $xml = file_get_contents(base_path('docs/tally-example.xml'));
        $this->upload($xml);
        $id = DB::table('accounting_links')->value('invoice_id');
        DB::table('invoice_checkouts')->insert(['invoice_id' => $id, 'reference' => (string) Str::uuid(), 'status' => 'review', 'provider' => 'stripe', 'amount' => 25000, 'currency' => 'USD', 'expires_at' => now()->addHour()]);
        $parts = explode('<TALLYMESSAGE>', $xml);
        $extra = explode('</TALLYMESSAGE>', $parts[2])[0];
        $both = str_replace('</REQUESTDATA>', '<TALLYMESSAGE>'.str_replace('RC-501', 'RC-502', $extra).'</TALLYMESSAGE></REQUESTDATA>', $xml);
        $this->upload($both);
        $this->get('/accounting')->assertSee('Check online payment');
        $this->assertDatabaseCount('workspace_payments', 6);
        DB::table('invoice_checkouts')->where('invoice_id', $id)->update(['status' => 'rejected']);
        $this->upload($both);
        $this->assertDatabaseCount('workspace_payments', 7);
        $this->get("/invoices/$id")->assertSee('300.00');
    }

    public function test_number_collisions_and_plan_limits_preserve_the_ledger(): void
    {
        $this->business();
        $xml = file_get_contents(base_path('docs/tally-example.xml'));
        $this->upload(str_replace('TL-501', 'DR-105', $xml));
        $this->get('/accounting')->assertSee('Invoice number already exists');
        config(['billing.plans.free.invoices' => 0]);
        $this->upload($xml);
        $this->get('/accounting')->assertSee('Plan limit reached');
        $this->assertDatabaseCount('workspace_invoices', 9);
        $this->assertDatabaseCount('accounting_links', 0);
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_other_owners_cannot_use_the_connection_or_read_run_history(): void
    {
        $this->get('/accounting')->assertRedirect('/login');
        $this->business('xero');
        $this->upload(file_get_contents(base_path('docs/tally-example.xml')));
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'])->assertSessionHasNoErrors();
        $this->post('/accounting/xero')->assertForbidden();
        $this->get('/accounting')->assertOk()->assertSee('No accounting runs yet.');
        Http::assertNothingSent();
    }
}
