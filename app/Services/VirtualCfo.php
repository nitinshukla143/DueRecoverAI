<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class VirtualCfo
{
    public const METRICS = ['sales' => 'Sales received', 'profit' => 'Cash profit', 'cost' => 'Expense ceiling'];

    public function __construct(private CashForecast $forecast) {}

    /** @return array{sales:int,cost:int,profit:int,excluded:int,margin:?float,breakdown:array<string,int>} */
    private function performance(array $scope, string $from, string $to): array
    {
        $rows = DB::table('bank_entries')->where($scope)->whereBetween('posted_on', [$from, $to])
            ->selectRaw('category,sum(case when amount>0 then amount else 0 end) as credits,sum(case when amount<0 then -amount else 0 end) as debits')->groupBy('category')->get();
        $sales = $cost = $excluded = 0;
        $breakdown = [];
        foreach ($rows as $row) {
            if ($row->category === 'Transfer') {
                continue;
            }
            if ($row->category === 'Sales') {
                $sales += (int) $row->credits;
            } else {
                $excluded += (int) $row->credits;
            }
            if ($row->debits > 0) {
                $key = $row->category ?? 'Other';
                $breakdown[$key] = ($breakdown[$key] ?? 0) + (int) $row->debits;
                $cost += (int) $row->debits;
            }
        }
        arsort($breakdown);
        $profit = $sales - $cost;
        $margin = $sales ? round(100 * $profit / $sales, 1) : null;

        return compact('sales', 'cost', 'profit', 'excluded', 'margin', 'breakdown');
    }

    private function goals(array $scope, string $today): array
    {
        $goals = $periods = [];
        foreach (DB::table('financial_goals')->where($scope)->whereNull('archived_at')->orderBy('deadline')->orderBy('id')->get() as $goal) {
            $end = min($goal->deadline, $today);
            $period = $goal->starts_on.'|'.$end;
            $periods[$period] ??= $this->performance($scope, $goal->starts_on, $end);
            $value = $periods[$period][$goal->metric];
            $start = CarbonImmutable::parse($goal->starts_on, 'UTC');
            $days = 1 + (int) $start->diffInDays(CarbonImmutable::parse($goal->deadline, 'UTC'));
            $elapsed = 1 + (int) $start->diffInDays(CarbonImmutable::parse($end, 'UTC'), false);
            $progress = round(100 * $value / $goal->target, 1);
            $cap = $goal->metric === 'cost';
            $met = $cap ? $value <= $goal->target : $value >= $goal->target;
            $pace = $elapsed > 0 ? (int) round($value * $days / $elapsed) : null;
            $status = match (true) {
                $elapsed <= 0 => 'Upcoming',
                ! $periods[$period]['sales'] && ! $periods[$period]['cost'] && ! $periods[$period]['excluded'] => 'No activity',
                $today > $goal->deadline => $met ? 'Met' : 'Missed',
                $cap && ! $met => 'Over limit',
                ! $cap && $met => 'Target reached',
                $cap ? $pace > $goal->target : $pace < $goal->target => 'At risk',
                default => 'On pace',
            };
            $goals[] = ['id' => $goal->id, 'label' => $goal->label, 'metric' => $goal->metric, 'target' => $goal->target, 'start' => $goal->starts_on, 'deadline' => $goal->deadline] + compact('value', 'progress', 'pace', 'status');
        }

        return $goals;
    }

    public function snapshot(object $workspace, string $currency, string $today): array
    {
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $day = CarbonImmutable::parse($today, 'UTC');
        $from = $day->subDays(29)->toDateString();
        $current = $this->performance($scope, $from, $today);
        $previous = $this->performance($scope, $day->subDays(59)->toDateString(), $day->subDays(30)->toDateString());
        $goals = $this->goals($scope, $today);
        $plan = $this->forecast->forWorkspace($workspace->id, $currency, $today);
        $cash = $plan['cash'];
        $weeks = $plan['weeks'];
        $stale = $plan['position'] && $plan['position']->as_of < $day->subDays(7)->toDateString();
        $runway = match (true) {
            $cash === null => 'Confirm cash',
            $stale => 'Refresh balance',
            $cash <= 0 => 'No cash buffer',
            ! $plan['trained'] => 'More history needed',
            default => 'Beyond 5 weeks'
        };
        $burn = null;
        $actions = [];
        if ($cash === null || $stale) {
            $actions[] = 'Confirm current cash before relying on the runway projection.';
        }
        if (! $plan['trained']) {
            $actions[] = 'Add four active weeks of posted bank activity to enable cash forecasting.';
        }
        if ($cash !== null && ! $stale && $cash <= 0) {
            $actions[] = 'Cash is at or below zero. Review the next committed payments.';
        }
        if ($plan['trained']) {
            $burn = (int) round((array_sum(array_column($weeks, 'expense')) - array_sum(array_column($weeks, 'income'))) / 5);
            if (! $stale && $cash > 0) {
                foreach ($weeks as $index => $week) {
                    if ($week['balance'] <= 0) {
                        $runway = 'Week '.($index + 1);
                        $actions[] = 'Projected closing cash reaches zero or less by '.$week['end'].'. Test the timing of committed expenses.';
                        break;
                    }
                }
            }
        }
        $atRisk = count(array_filter($goals, fn (array $goal): bool => in_array($goal['status'], ['At risk', 'Over limit'], true)));
        if ($atRisk) {
            $actions[] = 'Review targets marked At risk or Over limit before their deadlines.';
        }
        if (! $current['sales'] && ! $current['cost'] && ! $current['excluded']) {
            $actions[] = 'No recent operating activity is recorded. Check bank coverage before assessing profitability.';
        }
        if ($current['excluded']) {
            $actions[] = 'Review credits outside Sales before interpreting the margin.';
        }
        if ($current['profit'] < $previous['profit']) {
            $actions[] = 'Cash profit declined against the previous 30 days. Compare receipts and expense categories.';
        }
        if ($current['breakdown']) {
            $actions[] = array_key_first($current['breakdown']).' is the largest cash expense. Review the underlying debits for unusual charges.';
        }
        $actions = array_values(array_unique(array_merge($actions, $plan['alerts'])));
        if (! $actions) {
            $actions[] = 'Review the next five weekly closes against the reserve and set a financial goal.';
        }
        $score = $plan['score'];
        $name = $workspace->name;

        return compact('name', 'today', 'currency', 'from', 'current', 'previous', 'cash', 'burn', 'runway', 'weeks', 'goals', 'atRisk', 'score', 'actions');
    }

    public function generate(object $workspace, string $currency, string $today, string $frequency): int
    {
        $key = ['workspace_id' => $workspace->id, 'currency' => $currency, 'local_day' => $today, 'frequency' => $frequency];
        $query = DB::table('cfo_reports')->where($key);
        if ($id = (clone $query)->value('id')) {
            return $id;
        }
        $data = $this->snapshot($workspace, $currency, $today);
        DB::table('cfo_reports')->insertOrIgnore($key + ['snapshot' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'created_at' => now(), 'updated_at' => now()]);

        return $query->value('id');
    }
}
