<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ReceivablesReport
{
    public function snapshot(Ledger $ledger, string $currency): array
    {
        $invoices = $ledger->balances()->where('i.currency', $currency)->get();
        $ids = $ledger->invoices()->where('currency', $currency)->select('id');
        $payments = DB::table('workspace_payments')->whereIn('invoice_id', clone $ids)
            ->selectRaw('invoice_id, paid_on, sum(amount) as amount')->groupBy('invoice_id', 'paid_on');
        $last = [];
        $received = [];
        foreach ($payments->cursor() as $payment) {
            $month = substr($payment->paid_on, 0, 7);
            $received[$month] = ($received[$month] ?? 0) + (int) $payment->amount;
            $last[$payment->invoice_id] = max($last[$payment->invoice_id] ?? '', $payment->paid_on);
        }

        $pending = [];
        $holds = [];
        $promises = [];
        $reviews = DB::table('workspace_recovery')->whereIn('invoice_id', $ids)->whereNull('resolved_at')
            ->whereIn('state', ['pending', 'confirmed'])->select('invoice_id', 'state', 'disputed', 'balance', 'amount', 'promised_on');
        foreach ($reviews->cursor() as $review) {
            if ($review->state === 'pending') {
                $pending[$review->invoice_id] = true;
            }
            if ($review->disputed) {
                $holds[$review->invoice_id] = true;
            }
            if ($review->state === 'confirmed' && $review->amount) {
                $promises[$review->invoice_id] = $review;
            }
        }

        return compact('invoices', 'received', 'last', 'holds', 'promises', 'pending');
    }

    public static function typicalDelay(array $lags): ?int
    {
        return count($lags) >= 3 ? (int) round(collect($lags)->median()) : null;
    }

    public static function outstandingPromise(object $promise, int $balance): int
    {
        return min($balance, max(0, $promise->amount - ($promise->balance - $balance)));
    }

    public function build(Ledger $ledger, string $currency, int $months, int $days): array
    {
        $today = CarbonImmutable::parse($ledger->today, 'UTC');
        $trend = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $trend[$today->startOfMonth()->subMonths($i)->format('Y-m')] = ['issued' => 0, 'received' => 0];
        }
        $weeks = [];
        for ($i = 0; $i < $days; $i += 7) {
            $weeks[$today->addDays($i)->toDateString()] = ['promise' => 0, 'estimate' => 0];
        }

        ['invoices' => $invoices,'received' => $received,'holds' => $holds,'promises' => $promises,'last' => $last] = $this->snapshot($ledger, $currency);
        $plans = DB::table('payment_plans')->whereIn('id', $invoices->pluck('active_plan_id')->filter())->get()->keyBy('id');
        foreach ($trend as $month => $values) {
            $trend[$month]['received'] = $received[$month] ?? 0;
        }

        $age = ['Current' => 0, '1–30 days' => 0, '31–60 days' => 0, '61–90 days' => 0, '91+ days' => 0];
        $customers = [];
        $totals = ['outstanding' => 0, 'overdue' => 0, 'received' => array_sum(array_column($trend, 'received')),
            'forecast' => 0, 'held' => 0, 'undated' => 0, 'later' => 0];
        foreach ($invoices as $bill) {
            $month = substr($bill->issued_on, 0, 7);
            if (isset($trend[$month])) {
                $trend[$month]['issued'] += (int) $bill->total;
            }
            $id = $bill->customer_id;
            $customers[$id] ??= ['name' => $bill->customer, 'balance' => 0, 'overdue' => 0, 'eligible' => 0, 'onTime' => 0, 'lags' => []];
            $balance = (int) $bill->balance;
            $customers[$id]['balance'] += $balance;
            $totals['outstanding'] += $balance;
            $late = (int) CarbonImmutable::parse($bill->due_on, 'UTC')->diffInDays($today, false);
            $bucket = match (true) {
                $late <= 0 => 'Current',$late <= 30 => '1–30 days',$late <= 60 => '31–60 days',$late <= 90 => '61–90 days',default => '91+ days',
            };
            $age[$bucket] += $balance;
            if ($late > 0) {
                $customers[$id]['overdue'] += $balance;
                $totals['overdue'] += $balance;
            }
            if (isset($holds[$bill->id])) {
                $totals['held'] += $balance;

                continue;
            }
            if ($late > 0) {
                $customers[$id]['eligible']++;
                if (! $balance && $last[$bill->id] <= $bill->due_on) {
                    $customers[$id]['onTime']++;
                }
            }
            if (! $balance) {
                $customers[$id]['lags'][] = max(0, (int) CarbonImmutable::parse($bill->due_on, 'UTC')->diffInDays($last[$bill->id], false));
            }
        }

        foreach ($customers as &$customer) {
            $customer['score'] = $customer['eligible'] ? (int) round(100 * $customer['onTime'] / $customer['eligible']) : null;
            $customer['delay'] = self::typicalDelay($customer['lags']);
            unset($customer['lags']);
        }
        unset($customer);

        foreach ($invoices as $bill) {
            if (! $bill->balance || isset($holds[$bill->id])) {
                continue;
            }
            $remaining = (int) $bill->balance;
            if ($plan = $plans->get($bill->active_plan_id)) {
                foreach (PaymentPlans::timeline($plan, $remaining, $ledger->today) as $part) {
                    if ($part['remaining']) {
                        $this->allocate($weeks, $totals, $today, $days, $part['due'], $part['remaining'], 'promise');
                    }
                }

                continue;
            }
            $promise = $promises[$bill->id] ?? null;
            if ($promise) {
                $amount = self::outstandingPromise($promise, $remaining);
                $this->allocate($weeks, $totals, $today, $days, $promise->promised_on, $amount, 'promise');
                $remaining -= $amount;
            }
            $date = CarbonImmutable::parse($bill->due_on, 'UTC')->addDays($customers[$bill->customer_id]['delay'] ?? 0);
            $this->allocate($weeks, $totals, $today, $days, $date->toDateString(), $remaining, 'estimate');
        }
        $customers = collect($customers)->sortBy([['overdue', 'desc'], ['balance', 'desc'], ['name', 'asc']])->values()->all();
        $end = $today->addDays($days - 1)->toDateString();

        return compact('trend', 'weeks', 'age', 'customers', 'totals', 'end', 'currency', 'months', 'days') + [
            'today' => $ledger->today, 'workspace' => $ledger->workspace, 'scale' => Ledger::minor('1', $currency),
        ];
    }

    private function allocate(array &$weeks, array &$totals, CarbonImmutable $today, int $days, string $date, int $amount, string $type): void
    {
        $offset = (int) $today->diffInDays(CarbonImmutable::parse($date, 'UTC'), false);
        if ($offset < 0) {
            $totals['undated'] += $amount;
        } elseif ($offset >= $days) {
            $totals['later'] += $amount;
        } else {
            $week = $today->addDays(intdiv($offset, 7) * 7)->toDateString();
            $weeks[$week][$type] += $amount;
            $totals['forecast'] += $amount;
        }
    }

    public function tables(array $data): array
    {
        $totals = $data['totals'];
        $tables = [
            'Summary' => [['Metric', 'Amount'], ['Outstanding', $totals['outstanding']], ['Overdue', $totals['overdue']],
                ['Received in '.$data['months'].' months', $totals['received']], ['Forecast through '.$data['end'], $totals['forecast']],
                ['On dispute hold', $totals['held']], ['Past expected date', $totals['undated']], ['Beyond horizon', $totals['later']]],
            'Monthly activity' => [['Month', 'Invoiced', 'Received']],
            'Weekly forecast' => [['Week starting', 'Promises', 'Estimated', 'Total']],
            'Ageing' => [['Days past due', 'Balance']],
            'Customers' => [['Customer', 'Open', 'Overdue', 'On time', 'Eligible', 'Score / 100', 'Delay (days)']],
        ];
        foreach ($data['trend'] as $month => $values) {
            $tables['Monthly activity'][] = [$month, ...array_values($values)];
        }
        foreach ($data['weeks'] as $week => $values) {
            $tables['Weekly forecast'][] = [$week, $values['promise'], $values['estimate'], array_sum($values)];
        }
        foreach ($data['age'] as $bucket => $amount) {
            $tables['Ageing'][] = [$bucket, $amount];
        }
        foreach ($data['customers'] as $c) {
            $tables['Customers'][] = [$c['name'], $c['balance'], $c['overdue'], $c['onTime'], $c['eligible'], $c['score'] ?? '—', $c['delay'] ?? '—'];
        }

        return $tables;
    }

    public static function moneyColumn(string $table, int $index): bool
    {
        return $index > 0 && ($table !== 'Customers' || $index <= 2);
    }
}
