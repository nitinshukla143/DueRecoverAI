<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CashPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 5, 12)->setTime(12, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    public function test_sparse_history_keeps_commitments_separate_from_actuals(): void
    {
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '500', 'reserve' => '100'])->assertSessionHasNoErrors();
        $this->post('/cash-plan', ['action' => 'expense', 'category' => 'Payroll', 'label' => 'Pay team', 'amount' => '600', 'currency' => 'USD', 'due_on' => '2026-05-15'])->assertSessionHasNoErrors();
        $this->get('/cash-plan')->assertOk()->assertSee('Commitments only')->assertSee('Pay team')->assertSee('−100.00');
        $this->assertDatabaseCount('bank_entries', 0);
    }

    private function entry(string $date, int $amount, string $category, string $currency = 'USD'): int
    {
        return DB::table('bank_entries')->insertGetId(['workspace_id' => DB::table('workspaces')->value('id'), 'transaction_id' => fake()->uuid(), 'account' => 'Ops', 'amount' => $amount, 'posted_on' => $date, 'currency' => $currency, 'fee' => 0, 'reference' => '', 'category' => $category, 'description' => 'Bank row']);
    }

    private function history(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $date = today()->subDays(7 * $i)->toDateString();
            $this->entry($date, 10000, 'Sales');
            $this->entry($date, -6000, 'Payroll');
            $this->entry($date, -90000, 'Transfer');
            $this->entry($date, 50000, 'Sales', 'EUR');
        }
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '1000', 'reserve' => '500'])->assertSessionHasNoErrors();
    }

    private function expense(string $amount = '80'): int
    {
        $this->post('/cash-plan', ['action' => 'expense', 'currency' => 'USD', 'label' => 'Team', 'due_on' => '2026-05-14', 'amount' => $amount, 'category' => 'Payroll'])->assertSessionHasNoErrors();

        return DB::table('cash_expenses')->max('id');
    }

    public function test_flat_history_predicts_exact_cash_and_uses_plans_as_category_floor(): void
    {
        $this->history();
        $this->expense();
        $response = $this->get('/cash-plan')->assertOk()->assertViewHas('score', 100)->assertViewHas('active', 8);
        $weeks = $response->viewData('weeks');
        $this->assertSame(10000, $weeks[0]['income']);
        $this->assertSame(8000, $weeks[0]['expense']);
        $this->assertSame(6000, $weeks[1]['expense']);
        $this->assertSame(118000, $weeks[4]['balance']);
        $this->get('/cash-plan?currency=EUR')->assertViewHas('score', null)->assertViewHas('expenses', fn ($expenses): bool => $expenses->isEmpty());
    }

    public function test_predictive_budget_and_reserve_alerts_update_without_duplicate_limits(): void
    {
        $this->history();
        $this->expense('700');
        foreach (['900', '790'] as $limit) {
            $this->post('/cash-plan', ['action' => 'budget', 'currency' => 'USD', 'amount' => $limit, 'category' => 'Payroll'])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('cash_budgets', 1);
        $response = $this->get('/cash-plan')->assertOk()->assertSee('Payroll spending may exceed')->assertSee('Projected cash is below')->assertSee('2026-05-19');
        $this->assertSame(12000, $response->viewData('budgets')->first()->spent);
        $this->assertLessThan(100, $response->viewData('score'));
        $this->get('/dashboard')->assertOk()->assertSee('Projected cash is below');
        $this->post('/cash-plan', ['action' => 'remove', 'category' => 'Payroll', 'currency' => 'USD', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cash_budgets', 0);
    }

    public function test_link_consumes_one_matching_debit_and_cannot_be_reused(): void
    {
        $id = $this->expense();
        $other = $this->expense();
        $wrong = $this->entry('2026-05-12', -8000, 'Other', 'EUR');
        $right = $this->entry('2026-05-12', -8000, 'Other');
        $input = ['action' => 'link', 'expense' => $id, 'currency' => 'USD', 'confirm' => 1];
        $this->post('/cash-plan', ['entry' => $wrong] + $input)->assertSessionHasErrors('entry');
        $this->get('/cash-plan?edit='.$id)->assertOk()->assertSee('Link debit');
        $this->post('/cash-plan', ['entry' => $right] + $input)->assertSessionHasNoErrors();
        $this->post('/cash-plan', ['entry' => $right, 'expense' => $other] + $input)->assertSessionHasErrors('entry');
        $this->assertDatabaseHas('bank_entries', ['id' => $right, 'amount' => -8000, 'category' => 'Payroll']);
        $this->assertDatabaseCount('bank_entries', 2);
        $this->assertSame(8000, $this->get('/cash-plan')->viewData('weeks')[0]['committed']);
    }

    public function test_trend_changes_weekly_predictions_and_stale_snapshot_withholds_score(): void
    {
        $this->history();
        $this->entry('2026-05-12', 5000, 'Sales');
        $weeks = $this->get('/cash-plan')->viewData('weeks');
        $this->assertGreaterThan($weeks[0]['income'], $weeks[4]['income']);
        $this->travel(8)->days();
        $this->entry('2026-05-16', -1000, 'Fees');
        $this->get('/cash-plan')->assertViewHas('score', null)->assertViewHas('cash', 99000)->assertSee('Refresh the cash balance');
    }

    public function test_edit_cancel_and_workspace_isolation(): void
    {
        $id = $this->expense();
        $this->post('/cash-plan', ['expense' => $id, 'action' => 'expense', 'currency' => 'USD', 'amount' => '90', 'category' => 'Taxes', 'label' => 'Tax filing', 'due_on' => '2026-05-01'])->assertSessionHasNoErrors();
        $this->get('/cash-plan')->assertSee('Overdue expenses')->assertSee('Tax filing');
        $data = ['expense' => $id, 'action' => 'cancel', 'currency' => 'USD'];
        $this->post('/cash-plan', $data)->assertSessionHasErrors('confirm');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->post('/cash-plan', $data + ['confirm' => 1])->assertNotFound();
        $this->get('/cash-plan?edit='.$id)->assertNotFound();
        $this->get('/cash-plan')->assertDontSee('Tax filing');
        $this->flushSession();
        $this->actingAs(User::firstOrFail());
        $this->post('/cash-plan', $data + ['confirm' => 1])->assertSessionHasNoErrors();
        $this->get('/cash-plan')->assertDontSee('Overdue expenses');
        $this->assertDatabaseHas('cash_expenses', ['state' => 'cancelled', 'amount' => 9000]);
    }

    public function test_future_month_does_not_consume_current_budget_and_invalid_minor_units_are_rejected(): void
    {
        $this->post('/cash-plan', ['action' => 'budget', 'currency' => 'JPY', 'amount' => '1.50', 'category' => 'Taxes'])->assertSessionHasErrors('amount');
        $this->post('/cash-plan', ['action' => 'budget', 'currency' => 'USD', 'amount' => '100', 'category' => 'Taxes'])->assertSessionHasNoErrors();
        $this->post('/cash-plan', ['action' => 'expense', 'currency' => 'USD', 'amount' => '150', 'category' => 'Taxes', 'label' => 'Later', 'due_on' => '2026-06-01'])->assertSessionHasNoErrors();
        $response = $this->get('/cash-plan')->assertDontSee('Taxes spending may exceed');
        $this->assertSame(15000, $response->viewData('weeks')[2]['committed']);
        $this->assertSame(0, $response->viewData('budgets')->first()->expected);
    }

    public function test_negative_trend_alert_does_not_require_a_cash_snapshot(): void
    {
        for ($week = 0; $week < 4; $week++) {
            $this->entry(today()->subDays($week * 7)->toDateString(), -5000, 'Software');
        }
        $this->get('/cash-plan')->assertOk()->assertSee('Expected outflows exceed inflows')->assertViewHas('score', null);
    }
}
