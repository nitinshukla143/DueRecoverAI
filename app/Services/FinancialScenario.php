<?php

namespace App\Services;

class FinancialScenario
{
    public const CATEGORIES = ['Software', 'Travel', 'Facilities', 'Fees', 'Other'];

    /** @return array{weeks:array,closing:?int,low:?int,savings:int,deferred:int,breach:?string,ideas:array} */
    public function simulate(array $plan, object $scenario, string $currency): array
    {
        $balance = $low = $plan['cash'];
        $reserve = $plan['position']?->reserve;
        $breach = $balance !== null && $balance < $reserve ? 'today' : null;
        $deferred = $savings = 0;
        $weeks = $ideas = $opportunities = $flexible = [];
        $money = fn (int $amount): string => $currency.' '.Regional::money($amount, $currency);
        foreach ($plan['weeks'] as $index => $base) {
            $earned = (int) round($base['income'] * (100 + $scenario->growth) / 100);
            if ($index + $scenario->delay >= count($plan['weeks'])) {
                $deferred += $earned;
            }
            $income = (int) round(($plan['weeks'][$index - $scenario->delay]['income'] ?? 0) * (100 + $scenario->growth) / 100);
            $saved = (int) round($base['flexible'][$scenario->category] * $scenario->cut / 100);
            $savings += $saved;
            $expense = $base['expense'] - $saved;
            $adjustment = $index + 1 === $scenario->week ? $scenario->adjustment : 0;
            if ($balance !== null) {
                $balance += $income - $expense + $adjustment;
                $low = min($low, $balance);
                if ($balance < $reserve) {
                    $breach ??= $base['end'];
                }
            }
            foreach (self::CATEGORIES as $category) {
                $remaining = $base['flexible'][$category] - ($category === $scenario->category ? $saved : 0);
                $flexible[$index] = ($flexible[$index] ?? 0) + $remaining;
                $opportunities[$category] = ($opportunities[$category] ?? 0) + $remaining;
            }
            $weeks[] = ['end' => $base['end'], 'base' => $base['balance']] + compact('income', 'expense', 'adjustment', 'balance');
        }
        if (! $plan['trained']) {
            $ideas[] = 'Add four active weeks of bank history to estimate collections and flexible spending.';
        }
        if ($balance === null) {
            $ideas[] = 'Confirm current cash and a reserve in Cash plan to measure shortfalls.';
        }
        if ($breach) {
            $ideas[] = 'Review the reserve gap of '.$money($reserve - $low).'. The first shortfall is '.($breach === 'today' ? 'today.' : 'in the week ending '.$breach.'.');
        }
        if ($breach && $breach !== 'today') {
            for ($rate = 1; $rate <= 100; $rate++) {
                $recovered = 0;
                $residual = 0;
                foreach ($weeks as $index => $week) {
                    $recovered += (int) round($flexible[$index] * $rate / 100);
                    $residual = max($residual, $reserve - $week['balance'] - $recovered);
                }
                if ($residual === 0) {
                    $ideas[] = "A further $rate% cut across remaining flexible costs is the smallest whole percentage that keeps every weekly close at or above reserve. Check whether these costs can be reduced.";
                    break;
                }
            }
            if ($residual > 0) {
                $ideas[] = 'Even removing all remaining flexible costs leaves a peak shortfall of '.$money($residual).'. Check collection timing and one-time costs.';
            }
        }
        if ($deferred) {
            $ideas[] = 'Check payment dates with customers. The delay moves '.$money($deferred).' beyond the forecast.';
        }
        foreach ($plan['budgets'] as $budget) {
            if ($budget->expected > $budget->amount) {
                $ideas[] = 'Review '.$budget->category.' in the current plan. Expected spending exceeds the monthly limit by '.$money($budget->expected - $budget->amount).'.';
            }
        }
        arsort($opportunities);
        foreach (array_slice($opportunities, 0, 2, true) as $category => $remaining) {
            $potential = (int) round($remaining / 10);
            if ($potential) {
                $ideas[] = 'Review '.$category.' costs. A further 10% reduction in the remaining flexible estimate could save '.$money($potential).' over five weeks.';
            }
        }
        if (! $ideas) {
            $ideas[] = 'No reserve gap or flexible savings identified. Verify planned expenses before relying on the projection.';
        }
        $closing = $balance;

        return compact('weeks', 'closing', 'low', 'savings', 'deferred', 'breach', 'ideas');
    }
}
