<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InvoiceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Blue Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'];

    private const CUSTOMER = ['name' => 'Maple', 'email' => 'maple@example.test'];

    private const BILL = ['number' => 'INV-01', 'description' => 'Design', 'issued_on' => '2025-01-01', 'due_on' => '2025-02-01', 'amount' => '1234.56'];

    private const PAYMENT = ['reference' => 'TR-1', 'amount' => '234.55', 'paid_on' => '2025-01-05'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
    }

    private function createInvoice(): int
    {
        $this->post('/customers', self::CUSTOMER)->assertSessionHasNoErrors();
        $this->post('/invoices', self::BILL + ['customer_id' => DB::table('workspace_customers')->value('id')])->assertSessionHasNoErrors();

        return DB::table('workspace_invoices')->value('id');
    }

    public function test_partial_payment_and_settlement_reconcile_with_dashboard_and_pdf(): void
    {
        $id = $this->createInvoice();
        $url = "/invoices/$id";
        $this->get('/invoices')->assertSee('Overdue');
        $this->post("$url/payments", self::PAYMENT)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Partially paid')->assertSee('TR-1')->assertSee('USD 1,000.01');
        $this->get('/dashboard')->assertSee('USD 1,000.01')->assertSee('USD 234.55')->assertSee('1 past due');
        $pdf = $this->get("$url/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->post("$url/payments", self::PAYMENT)->assertSessionHasErrors('reference');
        $this->post("$url/payments", ['reference' => 'TR-2', 'amount' => '1000.02'] + self::PAYMENT)->assertSessionHasErrors('amount');
        $this->put($url, self::BILL)->assertSessionHasErrors('invoice');
        $this->post("$url/payments", ['reference' => 'TR-2', 'amount' => '1000.01'] + self::PAYMENT)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Paid')->assertDontSee('Record payment');
        $this->get('/dashboard')->assertSee('USD 1,234.56')->assertSee('All invoices have been paid.');
        $this->assertDatabaseCount('workspace_payments', 2);
    }

    public function test_customer_and_invoice_edits_and_currency_isolation(): void
    {
        $id = $this->createInvoice();
        $customer = DB::table('workspace_customers')->value('id');
        $this->post('/customers', ['email' => 'MAPLE@example.test'] + self::CUSTOMER)->assertSessionHasErrors('email');
        $this->put("/customers/$customer", ['name' => 'Evergreen'] + self::CUSTOMER)->assertSessionHasNoErrors();
        $this->delete("/customers/$customer")->assertSessionHasErrors('customer');
        $workspace = DB::table('workspaces')->value('id');
        $this->put("/workspaces/$workspace", ['currency' => 'JPY'] + self::BUSINESS);
        $this->put("/invoices/$id", ['amount' => '0.01', 'customer_id' => $customer] + self::BILL)->assertSessionHasNoErrors();
        $new = ['customer_id' => $customer, 'number' => 'INV-02'] + self::BILL;
        $this->post('/invoices', $new)->assertSessionHasErrors('amount');
        $this->post('/invoices', ['amount' => '9000'] + $new)->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertSee('USD 0.01')->assertSee('JPY 9,000')->assertSee('Evergreen');
    }

    public function test_foreign_ids_cannot_be_read_or_mutated(): void
    {
        $id = $this->createInvoice();
        $customer = DB::table('workspace_customers')->value('id');
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->get('/dashboard')->assertDontSee('Maple');
        $this->get("/invoices/$id")->assertNotFound();
        $this->get("/invoices/$id/pdf")->assertNotFound();
        $this->get("/invoices/$id/edit")->assertNotFound();
        $this->post("/invoices/$id/payments", self::PAYMENT)->assertNotFound();
        $this->put("/invoices/$id", self::BILL)->assertNotFound();
        $this->post('/invoices', ['customer_id' => $customer] + self::BILL)->assertSessionHasErrors('customer_id');
        $this->put("/customers/$customer", self::CUSTOMER)->assertNotFound();
        $this->delete("/customers/$customer")->assertNotFound();
        $this->assertDatabaseCount('workspace_payments', 0);
    }

    public function test_ageing_uses_local_dates_and_excludes_today(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01 12:00:00 UTC'));
        $this->post('/customers', self::CUSTOMER);
        $customer = DB::table('workspace_customers')->value('id');
        foreach ([0, 1, 30, 31, 60, 61] as $days) {
            $this->post('/invoices', [
                'customer_id' => $customer, 'number' => "B-$days",
                'due_on' => now('UTC')->subDays($days)->toDateString(), 'amount' => (string) ($days + 1),
            ] + self::BILL)->assertSessionHasNoErrors();
        }
        $this->get('/dashboard')->assertSee('5 past due')->assertSee('USD 188.00')
            ->assertSeeInOrder(['1–30 days', '33.00', '31–60 days', '93.00', '61+ days', '62.00']);
    }

    public function test_csv_is_atomic_and_reimport_is_rejected(): void
    {
        $header = $this->get('/imports/template')->getContent();
        $row = "Maple,maple@example.test,INV-01,Design,2025-01-01,2025-01-02,125.50\n";
        $upload = fn (string $data) => $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('bills.csv', $header.$data)]);
        $upload($row.$row)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('workspace_customers', 0);
        $this->assertDatabaseCount('workspace_invoices', 0);
        $upload($row)->assertSessionHasNoErrors();
        $upload($row)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('workspace_invoices', 1);
        $this->assertDatabaseHas('workspace_invoices', ['total' => 12550]);
    }

    public function test_excel_import_accepts_values_and_rejects_formulas(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([InvoiceImport::HEADER, ['Maple', 'maple@example.test', 'X-1', 'Design', '2025-01-01', '2025-02-01', 123.45]]);
        $file = UploadedFile::fake()->create('invoices.xlsx');
        (new Xlsx($book))->save($file->getPathname());
        $this->post('/imports', ['file' => $file])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_invoices', ['total' => 12345]);
        $book->getActiveSheet()->setCellValue('C2', 'X-2')->setCellValue('G2', '=1+1');
        (new Xlsx($book))->save($file->getPathname());
        $this->post('/imports', ['file' => $file])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('workspace_invoices', 1);
    }
}
