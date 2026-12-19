<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FinancialCopilot;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CopilotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 4, 1)->startOfDay());
        config(['services.openai.key' => null]);
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    private function fakeAssistant(array $response): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($response)]]]],
        ])]);
    }

    public function test_local_questions_match_their_metrics_without_provider_calls(): void
    {
        Http::fake();
        $this->get('/dashboard')->assertOk()->assertSee('Over 30 days overdue');
        foreach (FinancialCopilot::Questions as $intent => $question) {
            $this->post('/copilot', ['action' => 'ask', 'question' => $question])->assertOk()->assertViewHas('intent', $intent);
        }
        $this->post('/copilot', ['action' => 'ask', 'question' => 'What is past due?'])->assertSee('USD 3,425.00 is past due out of USD 6,600.00');
        $this->post('/copilot', ['action' => 'ask', 'question' => 'Delete overdue invoices'])->assertSee('Unsupported question');
        $this->post('/copilot', ['action' => 'ask', 'question' => 'What did we collect last year?'])->assertSee('Unsupported question');
        Http::assertNothingSent();
        $this->assertDatabaseCount('workspace_ai_usage', 0);
        $this->assertDatabaseCount('workspace_invoices', 9);
    }

    public function test_risk_and_strategy_separate_disputes_and_promises_from_collectible_work(): void
    {
        $response = $this->get('/copilot')->assertOk()->assertSee('Open dispute')->assertSee('Partial payment');
        $this->assertSame(['DR-105'], $response->viewData('steps')->pluck('number')->all());
        $this->assertSame(['DR-107'], $response->viewData('review')->pluck('number')->all());
        $this->assertSame(127500, $response->viewData('metrics')['Promises and installments']);
        $this->assertSame(75000, $response->viewData('risks')['More than 30 days overdue']);
        $this->assertSame(140000, $response->viewData('risks')['Disputed invoices need review']);
        $this->assertSame(342500, $response->viewData('risks')['At least half the balance is overdue']);
        DB::table('workspace_recovery')->whereNotNull('promised_on')->update(['promised_on' => today()->subDay()->toDateString()]);
        $late = $this->get('/copilot')->assertOk();
        $this->assertSame(127500, $late->viewData('risks')['Missed payment commitments']);
        $this->assertSame(0, $late->viewData('metrics')['Promises and installments']);
    }

    public function test_currency_filter_and_empty_workspace_isolation(): void
    {
        DB::table('workspace_invoices')->where('number', 'DR-109')->update(['currency' => 'JPY']);
        $this->get('/copilot?currency=JPY')->assertOk()->assertSee('JPY 165,000')->assertDontSee('DR-105')->assertSee('One customer holds');
        $this->get('/copilot?currency=USD')->assertOk()->assertSee('USD 4,950.00');
        $this->post('/copilot', ['currency' => 'EUR', 'action' => 'report'])->assertSessionHasErrors('currency');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'currency' => 'EUR', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->get('/copilot')->assertOk()->assertSee('EUR 0.00')->assertDontSee('Juniper Books')->assertSee('No alert thresholds');
        $this->get('/copilot?currency=USD')->assertSessionHasErrors('currency');
    }

    public function test_ai_can_classify_but_cannot_set_the_answer(): void
    {
        $this->fakeAssistant(['intent' => 'overdue']);
        $question = 'What remains beyond terms?';
        $this->post('/copilot', ['action' => 'interpret', 'question' => $question, 'consent' => 1])->assertOk()->assertSee('USD 3,425.00 is past due');
        Http::assertSent(function (Request $request) use ($question): bool {
            $input = json_decode($request['input'], true);

            return $request['store'] === false && $input === ['question' => $question, 'options' => FinancialCopilot::Questions];
        });
        $this->assertDatabaseCount('workspace_ai_usage', 1);
    }

    public function test_consent_and_privacy_block_external_access_while_local_pdf_remains_available(): void
    {
        $this->fakeAssistant([]);
        foreach (['interpret', 'brief'] as $action) {
            $this->post('/copilot', ['action' => $action, 'question' => 'Who owes us?'])->assertSessionHasErrors('consent');
        }
        DB::table('workspaces')->update(['private_ai' => true]);
        $this->get('/copilot')->assertDontSee('Generate AI report PDF');
        foreach (['interpret', 'brief'] as $action) {
            $this->post('/copilot', ['action' => $action, 'question' => 'Who owes us?', 'consent' => 1])->assertForbidden();
        }
        $this->post('/copilot', ['action' => 'report'])->assertOk()->assertDownload('executive-USD-2026-04-01.pdf');
        Http::assertNothingSent();
        $this->assertDatabaseCount('workspace_ai_usage', 0);
    }

    public function test_ai_pdf_uses_aggregates_without_contact_or_invoice_data(): void
    {
        $this->fakeAssistant(['summary' => 'Overdue exposure is material.', 'priority' => 'Review dispute documentation.']);
        $response = $this->post('/copilot', ['action' => 'brief', 'consent' => 1, 'question' => 'Private note'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        Http::assertSent(function (Request $request): bool {
            $input = json_decode($request['input'], true);

            return array_keys($input) === ['currency', 'amount_unit', 'metrics', 'alerts', 'invoice_counts'] && $input['metrics']['Overdue'] === 342500 && ! preg_match('/Juniper|DR-105|example.test|Private note/', $request->body());
        });
        $this->assertDatabaseCount('workspace_ai_usage', 1);
    }

    public function test_unverified_ai_figures_are_rejected(): void
    {
        $this->fakeAssistant(['summary' => 'Forecast is 999999.', 'priority' => 'Review documents.']);
        $this->post('/copilot', ['action' => 'brief', 'consent' => 1])->assertSessionHasErrors('assistant');
    }

    public function test_unknown_ai_intent_cannot_run_custom_commands(): void
    {
        $this->fakeAssistant(['intent' => 'delete']);
        $this->post('/copilot', ['action' => 'interpret', 'consent' => 1, 'question' => 'Delete invoices'])->assertSessionHasErrors('assistant');
        $this->assertDatabaseCount('workspace_invoices', 9);
    }

    public function test_exact_customer_questions_stay_local_and_ambiguous_matches_do_not_return_totals(): void
    {
        $this->fakeAssistant([]);
        $payload = ['action' => 'interpret', 'question' => 'How much does Juniper Books owe us?', 'consent' => 1];
        $this->post('/copilot', $payload)->assertOk()->assertSee('Juniper Books owes USD 2,400.00, including USD 750.00 overdue.');
        $this->post('/copilot', ['action' => 'ask', 'question' => 'Balance for Missing Company'])->assertSee('No unique customer match');
        DB::table('workspace_customers')->where('name', 'North Pier')->update(['name' => 'Juniper Books']);
        $this->post('/copilot', $payload)->assertSee('No unique customer match');
        Http::assertNothingSent();
        $this->assertDatabaseCount('workspace_ai_usage', 0);
    }
}
