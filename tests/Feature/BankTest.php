<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BankTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = "transaction_id,reference,currency,amount,posted_on,fee,description\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    private function upload(string $rows): TestResponse
    {
        return $this->post('/bank', ['account' => 'Operating', 'file' => UploadedFile::fake()->createWithContent('bank.csv', self::HEADER.$rows)]);
    }

    public function test_deposit_matches_net_of_fees_once_and_preserves_original_receipts(): void
    {
        $row = 'B1,Receipt-1,USD,648.50,'.today()->subDays(144)->toDateString().',1.50,Deposit';
        $this->upload($row)->assertSessionHasNoErrors();
        $this->upload($row)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bank_entries', 1);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->assertDatabaseHas('bank_entries', ['state' => 'automatic', 'amount' => 64850, 'fee' => 150]);
        $this->get('/bank')->assertOk()->assertSee('648.50')->assertSee('Receipt-1');
    }

    public function test_conflicts_and_invalid_amounts_reject_the_entire_statement(): void
    {
        $day = today()->toDateString();
        $this->upload("A,Receipt-1,USD,650,$day,0,Transfer")->assertSessionHasNoErrors();
        $this->upload("B,,USD,90,$day,,More\nA,Receipt-1,USD,699,$day,0,Transfer")->assertSessionHasErrors('file');
        $this->upload("C,,USD,90,$day,,More\nD,,JPY,12.34,$day,,Wrong")->assertSessionHasErrors('amount');
        $this->upload("E,,USD,60,$day,,More\nE,,USD,60,$day,,More")->assertSessionHasErrors('file');
        $this->assertDatabaseCount('bank_entries', 1);
    }

    public function test_ambiguous_or_premature_and_other_currency_credits_wait_for_review(): void
    {
        $day = today()->toDateString();
        $early = today()->subDays(155)->toDateString();
        $this->upload("A,Receipt-1,USD,650,$day,0,Transfer\nB,Receipt-1,USD,650,$day,0,Transfer\nC,Receipt-2,EUR,775,$day,0,Transfer\nD,Receipt-2,USD,775,$early,0,Early")->assertSessionHasNoErrors();
        $this->artisan('bank:reconcile')->assertSuccessful();
        $this->assertDatabaseCount('bank_links', 0);
        $this->get('/bank')->assertOk()->assertSee('EUR')->assertSee('USD');
    }

    public function test_manual_batch_requires_exact_total_and_unlink_prevents_rematching(): void
    {
        $day = today()->toDateString();
        $this->upload("A,,USD,1420,$day,5,Combined")->assertSessionHasNoErrors();
        $id = DB::table('bank_entries')->value('id');
        $keys = DB::table('workspace_payments')->whereIn('reference', ['Receipt-1', 'Receipt-2'])->pluck('id')->map(fn (int $id): string => 'receipt-'.$id)->all();
        $this->get('/bank?entry='.$id)->assertOk()->assertSee('1,425.00');
        $this->post('/bank/'.$id, ['action' => 'match', 'confirm' => 1, 'sources' => [$keys[0]]])->assertSessionHasErrors('file');
        $this->post('/bank/'.$id, ['action' => 'match', 'confirm' => 1, 'sources' => $keys])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bank_links', 2);
        $outstanding = $this->get('/bank/outstanding')->assertOk()->streamedContent();
        $this->assertStringContainsString('Receipt-3', $outstanding);
        $this->assertStringNotContainsString('Receipt-1', $outstanding);
        $this->upload("B,Receipt-1,USD,650,$day,0,Duplicate")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'B', 'state' => 'pending']);
        $this->post('/bank/'.$id, ['action' => 'unlink', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->artisan('bank:reconcile')->assertSuccessful();
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'A', 'state' => 'held']);
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'B', 'state' => 'automatic']);
        $this->post('/bank/'.DB::table('bank_entries')->where('transaction_id', 'B')->value('id'), ['action' => 'unlink', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->artisan('bank:reconcile')->assertSuccessful();
        $this->assertDatabaseCount('bank_links', 0);
    }

    public function test_reversed_refund_flags_existing_debit_and_excludes_it_from_settled_cash(): void
    {
        $day = today()->toDateString();
        $case = DB::table('payment_cases')->insertGetId(['payment_id' => DB::table('workspace_payments')->value('id'), 'kind' => 'refund', 'reference' => (string) Str::uuid(), 'external_id' => 're_demo', 'amount' => 4000, 'state' => 'succeeded', 'open' => false]);
        $this->upload("A,re_demo,USD,-41.25,$day,1.25,Refund")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bank_links', ['source' => 'refund', 'amount' => -4000]);
        DB::table('payment_cases')->where('id', $case)->update(['state' => 'failed']);
        $this->artisan('bank:reconcile')->assertSuccessful();
        $this->assertDatabaseHas('bank_entries', ['state' => 'review']);
        $this->get('/bank')->assertOk()->assertSee('Linked record changed')->assertSee('1 unresolved');
    }

    public function test_export_is_scoped_filtered_and_escapes_spreadsheet_formulas(): void
    {
        $day = today()->toDateString();
        $this->upload("A,Receipt-1,USD,650,$day,0,Transfer\nB,=1+2,JPY,-50,$day,0,=1+1")->assertSessionHasNoErrors();
        $body = $this->get('/bank/report?state=pending&account=OPERATING')->assertOk()->streamedContent();
        $this->assertStringContainsString("B,'=1+2,JPY,-50", $body);
        $this->assertStringContainsString("'=1+1", $body);
        $this->assertStringNotContainsString('Receipt-1', $body);
        $this->assertSame(self::HEADER, $this->get('/bank/report?template=1')->streamedContent());
        $id = DB::table('bank_entries')->value('id');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/bank')->assertOk()->assertDontSee('Receipt-1');
        $this->post('/bank/'.$id, ['action' => 'unlink', 'confirm' => 1])->assertNotFound();
        $this->assertStringNotContainsString('OPERATING', $this->get('/bank/report')->streamedContent());
    }

    public function test_excel_import_accepts_values_and_rejects_formulas(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([explode(',', trim(self::HEADER)), ['AX', 'Receipt-1', 'USD', 650, today()->toDateString(), 0, 'Transfer']]);
        foreach ([false, true] as $formula) {
            if ($formula) {
                $sheet->setCellValue('A2', 'AY')->setCellValue('D2', '=50+600');
            }
            $stream = fopen('php://temp', 'w+b');
            (new Xlsx($book))->save($stream);
            rewind($stream);
            $response = $this->post('/bank', ['account' => 'Operating', 'file' => UploadedFile::fake()->createWithContent('test.xlsx', stream_get_contents($stream))]);
            fclose($stream);
            if ($formula) {
                $response->assertSessionHasErrors('file');
            } else {
                $response->assertSessionHasNoErrors();
            }
        }
        $this->assertDatabaseCount('bank_entries', 1);
    }

    public function test_ambiguous_receipts_are_not_selected_and_new_receipts_match_on_schedule(): void
    {
        $day = today()->toDateString();
        DB::table('workspace_payments')->where('reference', 'Receipt-2')->update(['amount' => 65000, 'reference' => 'Receipt-1']);
        $this->upload("A,Receipt-1,USD,650,$day,,Ambiguous\nB,Confirmed,USD,23,$day,,Late")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bank_links', 0);
        DB::table('workspace_payments')->insert(['invoice_id' => DB::table('workspace_invoices')->where('number', 'DR-105')->value('id'), 'amount' => 2300, 'reference' => 'Confirmed', 'paid_on' => $day]);
        $this->artisan('bank:reconcile')->assertSuccessful();
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'A', 'state' => 'pending']);
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'B', 'state' => 'automatic']);
    }
}
