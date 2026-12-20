<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlobalBankTest extends TestCase
{
    use RefreshDatabase;

    private array $input;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        Http::preventStrayRequests();
        $this->date = now('UTC')->subDay()->toDateString();
        $this->input = ['starts_on' => $this->date, 'action' => 'sync', 'consent' => 1];
        $common = ['workspace' => DB::table('workspaces')->value('id'), 'account' => 'acc'];
        config(['services.global_bank_live' => false, 'services.bank_sources' => [
            'plaid' => $common + ['client_id' => 'client', 'secret' => 'fixture', 'access_token' => 'access'],
            'gocardless' => $common + ['secret_id' => 'fixture', 'secret_key' => 'fixture'],
            'setu' => $common + ['consent' => 'approved', 'session' => 'completed', 'token' => 'fixture', 'instance' => 'instance'],
        ]]);
    }

    private function plaid(): array
    {
        return ['transaction_id' => 'credit', 'account_id' => 'acc', 'pending' => false, 'date' => $this->date, 'amount' => -650, 'iso_currency_code' => 'USD', 'name' => 'Invoice payment', 'payment_meta' => ['reference_number' => 'Receipt-1']];
    }

    public function test_plaid_pagination_signs_matching_and_pause(): void
    {
        $a = $this->plaid();
        $b = ['transaction_id' => 'debit', 'amount' => 99.25, 'name' => 'Cloud hosting'] + $a;
        $pending = ['transaction_id' => 'unconfirmed', 'pending' => true] + $a;
        Http::fakeSequence()->push(['transactions' => [$a], 'total_transactions' => 3])->push(['transactions' => [$b, $pending], 'total_transactions' => 3])->push(['transactions' => [$a, $b], 'total_transactions' => 2]);
        $this->post('/bank/providers/plaid', $this->input)->assertRedirect();
        $this->artisan('bank:global')->assertSuccessful();
        $this->assertDatabaseCount('bank_entries', 2);
        $this->assertDatabaseHas('bank_entries', ['amount' => 65000, 'state' => 'automatic']);
        $this->assertDatabaseHas('bank_entries', ['amount' => -9925, 'category' => 'Software']);
        $this->get('/bank/insights')->assertOk()->assertSee('550.75');
        $this->get('/bank/feeds')->assertOk()->assertSee('Synced')->assertDontSee('fixture');
        $this->post('/bank/providers/plaid', ['action' => 'pause'])->assertRedirect();
        $this->artisan('bank:global')->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_gocardless_only_imports_booked_data_for_mapped_test_account(): void
    {
        Http::fakeSequence()->push(['access' => 'test'])->push(['id' => 'acc', 'institution_id' => 'SANDBOXFINANCE_SFIN0000'])->push(['transactions' => ['pending' => [['amount' => 400]], 'booked' => [['bookingDate' => $this->date, 'internalTransactionId' => 'id', 'transactionAmount' => ['currency' => 'EUR', 'amount' => '-14.25'], 'remittanceInformationUnstructured' => 'Account fees']]]]);
        $this->post('/bank/providers/gocardless', $this->input)->assertRedirect();
        $this->assertDatabaseCount('bank_entries', 1);
        $this->assertDatabaseHas('bank_entries', ['currency' => 'EUR', 'amount' => -1425, 'category' => 'Fees']);
    }

    public function test_non_sandbox_gocardless_is_blocked_in_test_mode(): void
    {
        Http::fakeSequence()->push(['access' => 'test'])->push(['id' => 'acc', 'institution_id' => 'LIVE']);
        $this->post('/bank/providers/gocardless', $this->input);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('bank_sources', ['state' => 'attention']);
    }

    public function test_setu_requires_matching_consent_and_only_imports_completed_deposit_session(): void
    {
        $txn = ['transactionTimestamp' => $this->date.'T12:00:00Z', 'txnId' => 'test', 'amount' => '250.00', 'type' => 'CREDIT', 'narration' => 'UPI payment'];
        $data = ['linkedAccRef' => 'acc', 'type' => 'deposit', 'summary' => ['currency' => 'INR'], 'transactions' => ['transaction' => [$txn]]];
        $session = ['id' => 'completed', 'consentId' => 'approved', 'status' => 'COMPLETED', 'fips' => [['accounts' => [['linkRefNumber' => 'acc', 'status' => 'DELIVERED', 'data' => ['account' => $data]]]]]];
        Http::fakeSequence()->push(['consentId' => 'other'] + $session)->push($session);
        $this->post('/bank/providers/setu', $this->input);
        $this->assertDatabaseCount('bank_entries', 0);
        $this->post('/bank/providers/setu', $this->input);
        $this->assertDatabaseHas('bank_entries', ['currency' => 'INR', 'amount' => 25000]);
        $this->artisan('bank:global')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_no_cross_workspace_or_unapproved_provider_requests(): void
    {
        $this->post('/bank/providers/plaid', ['consent' => 0] + $this->input)->assertSessionHasErrors('consent');
        config(['services.bank_sources.plaid.workspace' => 9999]);
        $this->post('/bank/providers/plaid', $this->input)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_owner_feedback_trains_only_local_model_and_preserves_ledger_amounts(): void
    {
        $csv = "transaction_id,reference,currency,amount,posted_on,fee,description\nA,,USD,-10,$this->date,0,Zilavo\nB,,USD,-20,$this->date,0,Zilavo";
        $this->post('/bank', ['account' => 'Operating', 'file' => UploadedFile::fake()->createWithContent('x.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bank_entries', ['category' => 'Other']);
        $id = DB::table('bank_entries')->where('transaction_id', 'A')->value('id');
        $this->post('/bank/categories/'.$id, ['category' => 'Travel'])->assertRedirect();
        $this->post('/bank/categories')->assertRedirect();
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'B', 'amount' => -2000, 'category' => 'Travel', 'classified_by' => 'model']);
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'A', 'category' => 'Travel', 'classified_by' => 'owner']);
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->post('/bank/categories/'.$id, ['category' => 'Taxes'])->assertNotFound();
        $this->post('/bank', ['account' => 'Operating', 'file' => UploadedFile::fake()->createWithContent('x.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bank_entries', ['transaction_id' => 'B', 'category' => 'Other']);
        Http::assertNothingSent();
    }

    public function test_mixed_currencies_and_prior_period_report_stay_separate(): void
    {
        $prior = now('UTC')->subDays(35)->toDateString();
        $csv = "transaction_id,reference,currency,amount,posted_on,fee,description\nA,,USD,400,$prior,0,Invoice\nB,,USD,-25,$this->date,0,Cloud hosting\nC,,EUR,200,$this->date,0,Invoice";
        $this->post('/bank', ['account' => 'Ops', 'file' => UploadedFile::fake()->createWithContent('cash.csv', $csv)])->assertSessionHasNoErrors();
        $this->get('/bank/insights')->assertOk()->assertSee('−425.00 vs prior period')->assertSee('+200.00 vs prior period');
        $this->assertStringContainsString('Software,model', $this->get('/bank/report')->streamedContent());
    }

    public function test_account_mismatch_on_later_page_imports_nothing(): void
    {
        Http::fakeSequence()->push(['transactions' => [$this->plaid()], 'total_transactions' => 2])->push(['transactions' => [['account_id' => 'unexpected', 'transaction_id' => 'other'] + $this->plaid()], 'total_transactions' => 2]);
        $this->post('/bank/providers/plaid', $this->input);
        $this->assertDatabaseCount('bank_entries', 0);
        $this->assertDatabaseHas('bank_sources', ['state' => 'attention']);
    }
}
