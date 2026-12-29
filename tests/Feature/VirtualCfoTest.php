<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VirtualCfoTest extends TestCase
{
    use RefreshDatabase;

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 6, 1)->setTime(10, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->workspace = DB::table('workspaces')->value('id');
        Http::preventStrayRequests();
        config(['services.openai.key' => null]);
    }

    private function row(int $amount, string $category, int $days = 0, string $currency = 'USD'): void
    {
        DB::table('bank_entries')->insert(['workspace_id' => $this->workspace, 'transaction_id' => fake()->uuid(), 'account' => 'Operating', 'posted_on' => today()->subDays($days)->toDateString(), 'currency' => $currency, 'amount' => $amount, 'fee' => 0, 'description' => 'Private vendor', 'category' => $category, 'reference' => '']);
    }

    public function test_profit_uses_sales_and_debits_without_transfers_or_unrelated_currency(): void
    {
        $this->row(100000, 'Sales');
        $this->row(-30000, 'Payroll');
        $this->row(-20000, 'Transfer');
        $this->row(50000, 'Other');
        $this->row(10000, 'Sales', 30);
        $this->row(40000, 'Sales', 0, 'GBP');
        $data = $this->get('/cfo')->assertOk()->viewData('data');
        $this->assertSame(70000, $data['current']['profit']);
        $this->assertSame(70.0, $data['current']['margin']);
        $this->assertSame(50000, $data['current']['excluded']);
        $this->assertSame(10000, $data['previous']['profit']);
        Http::assertNothingSent();
    }

    private function goal(string $metric = 'sales', string $target = '500'): void
    {
        $this->post('/cfo', ['action' => 'goal', 'currency' => 'USD', 'label' => 'Private target', 'metric' => $metric, 'target' => $target, 'starts_on' => '2026-05-30', 'deadline' => '2026-06-03'])->assertSessionHasNoErrors();
    }

    public function test_goal_pace_and_limit_direction_use_only_period_activity(): void
    {
        $this->goal();
        $this->goal('cost', '50');
        $this->goal('profit', '20');
        $this->row(10000, 'Sales');
        $this->row(999999, 'Sales', 3);
        $this->row(-7000, 'Fees');
        $data = $this->get('/cfo')->assertOk()->viewData('data');
        $this->assertSame(2, $data['atRisk']);
        $this->assertSame(['At risk', 'Over limit', 'Target reached'], array_column($data['goals'], 'status'));
        $this->assertSame(16667, $data['goals'][0]['pace']);
        $this->travel(4)->days();
        $this->row(70000, 'Sales');
        $this->assertSame('Missed', $this->get('/cfo')->viewData('data')['goals'][0]['status']);
        $this->post('/cfo', ['currency' => 'USD', 'action' => 'archive', 'goal' => $data['goals'][0]['id'], 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->get('/cfo')->viewData('data')['goals']);
    }

    public function test_sparse_data_withholds_margin_and_runway(): void
    {
        $this->goal('cost');
        $data = $this->get('/cfo')->assertOk()->viewData('data');
        $this->assertNull($data['current']['margin']);
        $this->assertSame('Confirm cash', $data['runway']);
        $this->assertSame('No activity', $data['goals'][0]['status']);
        $this->post('/cash-plan', ['currency' => 'USD', 'action' => 'position', 'balance' => '150', 'reserve' => '10']);
        $this->assertSame('More history needed', $this->get('/cfo')->viewData('data')['runway']);
    }

    public function test_runway_uses_first_projected_nonpositive_close_and_suppresses_stale_estimates(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->row(-5000, 'Payroll', 7 * $i);
        }
        $this->post('/cash-plan', ['currency' => 'USD', 'action' => 'position', 'balance' => '150', 'reserve' => '10'])->assertSessionHasNoErrors();
        $data = $this->get('/cfo')->assertOk()->viewData('data');
        $this->assertSame('Week 3', $data['runway']);
        $this->assertSame(5000, $data['burn']);
        $this->travel(8)->days();
        $this->assertSame('Refresh balance', $this->get('/cfo')->viewData('data')['runway']);
    }

    public function test_local_schedule_is_idempotent_and_archived_report_is_frozen(): void
    {
        $this->row(30000, 'Sales');
        DB::table('workspaces')->update(['timezone' => 'America/New_York']);
        $prefs = ['currency' => 'USD', 'action' => 'schedule', 'frequency' => 'weekly', 'hour' => 7];
        $this->post('/cfo', $prefs)->assertSessionHasNoErrors();
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->assertDatabaseCount('cfo_reports', 0);
        $this->travel(1)->hours();
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->row(70000, 'Sales');
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->assertDatabaseCount('cfo_reports', 1);
        $report = DB::table('cfo_reports')->first();
        $this->assertStringNotContainsString('sales', $report->snapshot);
        $this->assertSame(30000, json_decode(Crypt::decryptString($report->snapshot), true)['current']['sales']);
        $this->assertSame(100000, $this->get('/cfo')->viewData('data')['current']['sales']);
        $this->assertStringStartsWith('%PDF', $this->get('/cfo/reports/'.$report->id)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->post('/cfo', ['frequency' => 'off'] + $prefs);
        $this->travel(7)->days();
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->assertDatabaseCount('cfo_reports', 1);
        Http::assertNothingSent();
    }

    public function test_monthly_reporting_runs_only_on_first_local_day(): void
    {
        $this->post('/cfo', ['action' => 'schedule', 'currency' => 'EUR', 'frequency' => 'monthly', 'hour' => 9])->assertSessionHasNoErrors();
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->assertDatabaseHas('cfo_reports', ['currency' => 'EUR', 'local_day' => '2026-06-01']);
        $this->travel(1)->days();
        $this->artisan('cfo:reports')->assertSuccessful();
        $this->assertDatabaseCount('cfo_reports', 1);
    }

    public function test_other_owner_cannot_read_reports_or_change_goals(): void
    {
        $this->goal();
        $this->post('/cfo', ['currency' => 'USD', 'action' => 'generate'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/cfo')->assertOk()->assertDontSee('Private target');
        $this->get('/cfo/reports/'.DB::table('cfo_reports')->value('id'))->assertNotFound();
        $this->post('/cfo', ['currency' => 'USD', 'action' => 'archive', 'goal' => DB::table('financial_goals')->value('id'), 'confirm' => 1])->assertNotFound();
    }

    public function test_ai_commentary_requires_consent_and_sends_aggregates_only(): void
    {
        config(['services.openai.key' => 'fixture']);
        DB::table('workspaces')->update(['private_ai' => false]);
        $this->goal();
        $this->row(12000, 'Sales');
        $input = ['currency' => 'USD', 'action' => 'brief'];
        $this->post('/cfo', $input)->assertSessionHasErrors('consent');
        Http::assertNothingSent();
        $text = json_encode(['summary' => 'Sales exceed costs.', 'priority' => 'Review the expense plan.']);
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]]])]);
        $this->post('/cfo', $input + ['consent' => 1])->assertOk()->assertSee('Sales exceed costs.');
        Http::assertSent(fn (Request $request): bool => ! str_contains($request['input'], 'Private') && json_decode($request['input'], true)['cash_sales'] === 12000);
        DB::table('workspaces')->update(['private_ai' => true]);
        $this->post('/cfo', $input + ['consent' => 1])->assertForbidden();
        Http::assertSentCount(1);
    }
}
