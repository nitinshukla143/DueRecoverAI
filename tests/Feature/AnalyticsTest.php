<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'America/New_York', 'locale' => 'en'];

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-04-01 01:00 UTC'));
        config(['services.openai.key' => null]);
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->post('/customers', ['name' => '=Test', 'email' => 'example@example.test']);
        $this->customer = DB::table('workspace_customers')->value('id');
    }

    private function invoice(string $due, string $amount = '100'): int
    {
        $this->post('/invoices', ['customer_id' => $this->customer, 'number' => 'INV-'.(DB::table('workspace_invoices')->count() + 1),
            'issued_on' => '2026-01-01', 'due_on' => $due, 'description' => 'Design', 'amount' => $amount])->assertSessionHasNoErrors();

        return DB::table('workspace_invoices')->max('id');
    }

    private function receipt(int $id, string $date, string $amount = '100'): void
    {
        $this->post("/invoices/$id/payments", ['paid_on' => $date, 'amount' => $amount, 'reference' => 'R-'.$date])->assertSessionHasNoErrors();
    }

    private function promise(int $id, string $date): void
    {
        $url = "/invoices/$id/recovery";
        $this->post($url, ['manual' => 1, 'kind' => 'reply', 'body' => 'Payment planned', 'received_on' => '2026-03-01']);
        $this->patch($url.'/'.DB::table('workspace_recovery')->max('id'), ['action' => 'approve', 'amount' => '40', 'promised_on' => $date])->assertSessionHasNoErrors();
    }

    public function test_forecast_accounts_for_every_open_cent_without_counting_a_receipt_twice(): void
    {
        $id = $this->invoice('2026-03-01', '100.25');
        $this->promise($id, '2026-04-01');
        $this->receipt($id, '2026-03-30', '10.10');
        $this->invoice('2026-04-29', '25.55');
        $this->invoice('2026-04-30', '51');
        $disputed = $this->invoice('2026-03-05', '20');
        $this->post("/invoices/$disputed/recovery", ['kind' => 'reply', 'body' => 'Incorrect charge', 'received_on' => '2026-03-28']);
        $response = $this->get('/analytics?days=30&months=3')->assertOk()->assertViewHas('today', '2026-03-31');
        $this->assertSame(['outstanding' => 18670, 'overdue' => 11015, 'received' => 1010, 'forecast' => 5545, 'held' => 2000, 'undated' => 6025, 'later' => 5100], $response->viewData('totals'));
        $this->assertSame(2990, $response->viewData('weeks')['2026-03-31']['promise']);
        $this->assertSame(1, $response->viewData('customers')[0]['eligible']);
        $this->assertSame(10645, $this->get('/analytics?days=60')->viewData('totals')['forecast']);
    }

    public function test_score_uses_final_payment_date_and_forecast_uses_median_delay(): void
    {
        $first = $this->invoice('2026-03-01');
        $this->receipt($first, '2026-02-25', '20');
        $this->receipt($first, '2026-03-01', '80');
        $this->receipt($this->invoice('2026-03-01'), '2026-03-09');
        $this->receipt($this->invoice('2026-03-01'), '2026-03-15');
        $this->invoice('2026-03-30');
        $this->invoice('2026-03-31');
        $report = $this->get('/analytics')->assertOk();
        $report->assertSee('data-label="Score"', false)->assertSee('data-label="Median delay"', false);
        $score = $report->viewData('customers')[0];
        $this->assertSame(25, $score['score']);
        $this->assertSame(8, $score['delay']);
        $this->assertSame(20000, $report->viewData('weeks')['2026-04-07']['estimate']);
        $this->assertSame(28000, $report->viewData('trend')['2026-03']['received']);
        $this->assertSame(10000, $report->viewData('age')['Current']);
    }

    public function test_missed_promises_and_overdue_balances_are_not_assumed_to_arrive_today(): void
    {
        $this->promise($this->invoice('2026-03-10'), '2026-03-12');
        $report = $this->get('/analytics')->assertOk();
        $this->assertSame(0, $report->viewData('totals')['forecast']);
        $this->assertSame(10000, $report->viewData('totals')['undated']);
    }

    public function test_exports_use_selected_currency_and_excel_preserves_literal_customer_names(): void
    {
        $this->invoice('2026-04-01', '88.15');
        $this->put('/workspaces/'.DB::table('workspaces')->value('id'), ['currency' => 'JPY'] + self::BUSINESS);
        $this->invoice('2026-04-10', '2100');
        $this->get('/analytics')->assertSee('JPY 2,100')->assertDontSee('88.15');
        $report = $this->get('/analytics?currency=USD')->assertSee('USD 88.15');
        $this->assertNull($report->viewData('customers')[0]['score']);
        $pdf = $this->get('/analytics/export/pdf?currency=USD')->assertOk()->assertDownload('receivables-USD-2026-03-31.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $response = $this->get('/analytics/export/xlsx?currency=USD&days=90&months=12')->assertOk()->assertDownload('receivables-USD-2026-03-31.xlsx');
        $file = tmpfile();
        try {
            fwrite($file, $response->streamedContent());
            $book = (new Xlsx)->load(stream_get_meta_data($file)['uri']);
            $this->assertSame(5, $book->getSheetCount());
            $this->assertEquals(88.15, $book->getSheetByName('Summary')->getCell('B5')->getValue());
            $this->assertSame(17, $book->getSheetByName('Weekly forecast')->getHighestDataRow());
            $this->assertSame(16, $book->getSheetByName('Monthly activity')->getHighestDataRow());
            $name = $book->getSheetByName('Customers')->getCell('A5');
            $this->assertSame('=Test', $name->getValue());
            $this->assertFalse($name->isFormula());
        } finally {
            fclose($file);
        }
    }

    public function test_guests_and_other_workspaces_cannot_read_data_or_select_foreign_currency(): void
    {
        $this->invoice('2026-04-10', '75.11');
        $this->post('/logout');
        $this->get('/analytics')->assertRedirectToRoute('login');
        $this->get('/analytics/export/pdf')->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create())->post('/onboarding', ['currency' => 'EUR'] + self::BUSINESS);
        $this->get('/analytics')->assertSee('Your first report')->assertDontSee('75.11');
        $this->get('/analytics/export/xlsx?currency=USD')->assertSessionHasErrors('currency');
        $this->get('/analytics?months=999&days=10')->assertSessionHasErrors(['months', 'days']);
        $this->get('/analytics/export/csv')->assertNotFound();
    }
}
