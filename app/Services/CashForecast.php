<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CashForecast
{
    /** @param array<int,int> $samples Weekly minor units indexed from oldest to newest. */
    private function predict(array $samples, int $count, int $ahead): int
    {
        $mean = array_sum($samples) / $count;
        $center = ($count - 1) / 2;
        $covariance = 0;
        $variance = 0;
        for ($index = 0; $index < $count; $index++) {
            $x = $index - $center;
            $covariance += $x * (($samples[$index] ?? 0) - $mean);
            $variance += $x * $x;
        }
        $slope = $covariance / ($variance + 12);

        return (int) round(max(0, min(2 * $mean, $mean + $slope * ($center + $ahead))));
    }

    public function build(Ledger $ledger, string $currency): array
    {
        return $this->forWorkspace($ledger->workspace->id, $currency, $ledger->today);
    }

    public function forWorkspace(int $workspace, string $currency, string $date): array
    {
        $scope = ['workspace_id' => $workspace, 'currency' => $currency];
        $today = CarbonImmutable::parse($date, 'UTC');
        $month = $today->startOfMonth()->toDateString();
        $position = DB::table('cash_positions')->where($scope)->first();
        $bank = DB::table('bank_entries')->where($scope)->where('posted_on', '<=', $date);
        $cash = $position ? $position->balance + (int) (clone $bank)->where('posted_on', '>', $position->as_of)->sum('amount') : null;
        $stale = $position && $position->as_of < $today->subDays(7)->toDateString();
        $alerts = [];
        if ($stale) {
            $alerts[] = 'Refresh the cash balance. The last confirmation is over seven days old.';
        }
        $observed = [];
        $spend = [];
        $history = [];
        $categories = array_keys(TransactionClassifier::EXAMPLES);
        foreach ((clone $bank)->where('posted_on', '>=', $today->subDays(55)->toDateString())->selectRaw("posted_on,coalesce(category,'Other') as label,sum(case when amount>0 then amount else 0 end) as incoming,sum(case when amount<0 then -amount else 0 end) as outgoing")->groupBy('posted_on', 'category')->get() as $row) {
            if ($row->label === 'Transfer') {
                continue;
            }
            $bucket = 7 - intdiv((int) CarbonImmutable::parse($row->posted_on, 'UTC')->diffInDays($today), 7);
            $observed[$bucket] = true;
            $history['income'][$bucket] = ($history['income'][$bucket] ?? 0) + (int) $row->incoming;
            $history[$row->label][$bucket] = ($history[$row->label][$bucket] ?? 0) + (int) $row->outgoing;
            if ($row->posted_on >= $month) {
                $spend[$row->label] = ($spend[$row->label] ?? 0) + (int) $row->outgoing;
            }
        }
        $active = count($observed);
        $trained = $active >= 4;
        $start = $active ? min(array_keys($observed)) : 0;
        $estimate = function (string $key, int $ahead) use ($history, $start, $trained): int {
            if (! $trained) {
                return 0;
            }
            $samples = [];
            foreach ($history[$key] ?? [] as $index => $value) {
                $samples[$index - $start] = $value;
            }

            return $this->predict($samples, 8 - $start, $ahead);
        };
        $planned = [];
        $monthPlans = [];
        $overdue = 0;
        $upcoming = DB::table('cash_expenses')->where($scope)->where('state', 'planned')->where('due_on', '<=', $today->addDays(35)->toDateString());
        foreach ($upcoming->selectRaw('category,due_on,sum(amount) as total')->groupBy('category', 'due_on')->get() as $item) {
            $day = max(1, (int) $today->diffInDays(CarbonImmutable::parse($item->due_on, 'UTC'), false));
            $week = intdiv($day - 1, 7) + 1;
            $planned[$week][$item->category] = ($planned[$week][$item->category] ?? 0) + (int) $item->total;
            if ($item->due_on <= $today->endOfMonth()->toDateString()) {
                $monthPlans[$week][$item->category] = ($monthPlans[$week][$item->category] ?? 0) + (int) $item->total;
            }
            if ($item->due_on < $date) {
                $overdue += (int) $item->total;
            }
        }
        if ($overdue) {
            $alerts[] = 'Overdue expenses remain open. Link posted debits or update the due dates.';
        }
        $weeks = [];
        $projected = $spend;
        $balance = $cash;
        $low = $cash;
        $breach = null;
        $negative = null;
        for ($week = 1; $week <= 5; $week++) {
            $end = $today->addDays($week * 7)->toDateString();
            $income = $estimate('income', $week);
            $expense = 0;
            $flexible = [];
            $days = max(0, min(7, $today->daysInMonth - $today->day - 7 * ($week - 1)));
            foreach ($categories as $category) {
                $prediction = $estimate($category, $week);
                $flexible[$category] = max(0, $prediction - ($planned[$week][$category] ?? 0));
                $expense += max($prediction, $planned[$week][$category] ?? 0);
                $projected[$category] = ($projected[$category] ?? 0) + max((int) round($prediction * $days / 7), $monthPlans[$week][$category] ?? 0);
            }
            if ($balance !== null) {
                $balance += $income - $expense;
                $low = min($low, $balance);
                if ($balance < $position->reserve) {
                    $breach ??= $end;
                }
                if ($balance < 0) {
                    $negative ??= $end;
                }
            }
            $committed = array_sum($planned[$week] ?? []);
            $weeks[] = compact('end', 'income', 'expense', 'balance', 'committed', 'flexible');
        }
        if ($negative) {
            $alerts[] = "Cash may fall below zero by $negative. Review upcoming payments.";
        }
        if ($breach) {
            $alerts[] = "Projected cash is below the reserve for the week ending $breach.";
        }
        if ($cash !== null && $cash < $position->reserve) {
            $alerts[] = 'Current cash is below your reserve.';
        }
        $budgets = DB::table('cash_budgets')->where($scope)->where('month', $month)->get();
        $over = 0;
        foreach ($budgets as $budget) {
            $budget->spent = $spend[$budget->category] ?? 0;
            $budget->expected = $projected[$budget->category] ?? 0;
            if ($budget->expected > $budget->amount) {
                $over++;
                $alerts[] = $budget->category.($budget->spent > $budget->amount ? ' spending exceeds the monthly budget.' : ' spending may exceed the monthly budget.');
            }
        }
        $score = null;
        $parts = [];
        $in = array_sum(array_column($weeks, 'income'));
        $out = array_sum(array_column($weeks, 'expense'));
        if ($trained && $position && ! $stale) {
            $parts = ['Reserve' => $low < 0 ? 0 : ($low < $position->reserve ? 20 : 45), 'Inflow coverage' => $out ? (int) round(35 * min(1, $in / $out)) : 35, 'Budget adherence' => $budgets->count() ? (int) round(20 * (1 - $over / $budgets->count())) : null];
            $score = (int) round(100 * array_sum($parts) / ($budgets->count() ? 100 : 80));
        }
        if ($trained && $in < $out) {
            $alerts[] = 'Expected outflows exceed inflows over the next five weeks.';
        }

        return compact('cash', 'active', 'trained', 'alerts', 'weeks', 'budgets', 'position', 'low', 'score', 'parts', 'month');
    }
}
