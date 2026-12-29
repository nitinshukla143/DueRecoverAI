<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RevenueInsights
{
    /** @return array{currencies:array,opening:int,lost:int,trials:int,converted:int,upcoming:array,watchCount:int,cohorts:array} */
    public function report(): array
    {
        $now = CarbonImmutable::now('UTC');
        $start = $now->subDays(30)->toDateTimeString();
        $through = $now->addDays(30)->toDateTimeString();
        $today = $now->toDateTimeString();
        $currencies = [];
        $gross = DB::table('workspace_billing_events as e')
            ->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')
            ->where('e.type', 'paid')->where('e.occurred_at', '<=', $today)
            ->groupBy('e.currency')->selectRaw('e.currency,sum(e.amount) as total,count(distinct s.workspace_id) as customers')->get()->keyBy('currency');
        foreach (['USD', 'INR'] as $currency) {
            $history = $gross->get($currency);
            $currencies[$currency] = ['mrr' => 0, 'scheduled' => 0, 'floor' => 0, 'forecast' => 0, 'arr' => 0, 'renewals' => 0, 'exposed' => 0, 'customers' => $history?->customers ?? 0, 'ltv' => $history ? (int) round($history->total / $history->customers) : null];
        }
        $events = DB::table('workspace_billing_events')->where('occurred_at', '<=', $today)
            ->selectRaw("subscription_id,min(case when type='paid' then occurred_at end) as first_paid,
            max(case when type='paid' then occurred_at end) as last_paid,
            max(case when type='failed' then occurred_at end) as last_failed,
            min(case when type='ended' then occurred_at end) as ended_at")->groupBy('subscription_id');
        $latest = Subscriptions::active()->selectRaw('workspace_id,max(id) as latest')->groupBy('workspace_id');
        $rows = DB::table('workspace_subscriptions as s')->joinSub($events, 'e', 'e.subscription_id', '=', 's.id')
            ->leftJoinSub($latest, 'a', 'a.workspace_id', '=', 's.workspace_id')
            ->join('workspaces as w', 'w.id', '=', 's.workspace_id')
            ->whereNotNull('e.first_paid')->where('s.paid_until', '>', $start)
            ->select('a.latest', 's.workspace_id', 's.id', 's.status', 's.provider', 's.plan', 's.next_plan', 's.change_state', 's.cycle', 's.cancel_requested', 's.paid_until', 'e.first_paid', 'e.last_paid', 'e.last_failed', 'e.ended_at', 'w.name')
            ->orderBy('s.paid_until')->cursor();
        $openingSet = $currentSet = $upcoming = [];
        $exposure = [];
        $mature = $now->subDays(60)->toDateTimeString();
        $watchCount = 0;
        foreach ($rows as $s) {
            if ($s->first_paid <= $start && ($s->ended_at ?? $s->paid_until) > $start) {
                $openingSet[$s->workspace_id] = $s->provider.($s->first_paid <= $mature ? '-established' : '-new');
            }
            if ($s->latest !== null && $s->latest !== $s->id) {
                continue;
            }
            $active = in_array($s->status, ['active', 'completed'], true) && $s->paid_until > $today;
            $failed = $s->last_failed > $s->last_paid;
            $stopping = $s->cancel_requested || $s->status === 'completed';
            $uncertain = $s->change_state === 'unconfirmed';
            $currency = $s->provider === 'stripe' ? 'USD' : 'INR';
            $key = strtolower($currency);
            $monthly = config("billing.plans.$s->plan.$key") * 100;
            $segment = $s->provider.($s->first_paid <= $start ? '-established' : '-new');
            if ($active) {
                $currentSet[$s->workspace_id] = true;
                if (! $stopping) {
                    $currencies[$currency]['mrr'] += $monthly;
                    $currencies[$currency]['arr'] += $monthly * 12;
                }
                if (! $stopping) {
                    $next = $s->paid_until <= $through && $s->change_state === 'scheduled' && $s->next_plan ? $s->next_plan : $s->plan;
                    $runRate = config("billing.plans.$next.$key") * 100;
                    $currencies[$currency]['scheduled'] += $runRate;
                    if ($s->paid_until > $through) {
                        $currencies[$currency]['floor'] += $monthly;
                    } else {
                        $exposure[$currency][$segment] = ($exposure[$currency][$segment] ?? 0) + $runRate;
                    }
                }
                if ($s->paid_until > $through) {
                    continue;
                }
                $target = $s->change_state === 'scheduled' ? $s->next_plan : $s->plan;
                $charge = config("billing.plans.$target.$key") * 100 * ($s->cycle === 'annual' ? 12 : 1);
                if (! $stopping && ! $uncertain) {
                    $currencies[$currency]['renewals'] += $charge;
                }
                if ($stopping || $failed || $uncertain) {
                    $currencies[$currency]['exposed'] += $monthly;
                }
            } elseif (! $failed || $s->status !== 'active' || $stopping) {
                continue;
            }
            $reason = match (true) {
                $stopping => 'Ending · confirm offboarding',
                $failed => 'Payment failed · check provider',
                $uncertain => 'Change unconfirmed · reconcile',
                $s->change_state === 'scheduled' => 'Plan change · check new limits',
                default => 'On track · monitor renewal',
            };
            $priority = ($failed || $uncertain) && ! $stopping ? 0 : ($stopping ? 1 : 2);
            $watchCount++;
            $upcoming[$priority] ??= [];
            if (count($upcoming[$priority]) < 10) {
                $upcoming[$priority][] = ['segment' => $active && ! $stopping ? $segment : null, 'workspace' => $s->workspace_id, 'name' => $s->name, 'until' => $s->paid_until, 'reason' => $reason, 'plan' => $s->plan, 'currency' => $currency, 'amount' => $active && ! $stopping && ! $uncertain ? $charge : null];
            }
        }
        ksort($upcoming);
        $upcoming = array_slice(array_merge([], ...array_values($upcoming)), 0, 10);
        $opening = count($openingSet);
        $lost = count(array_diff_key($openingSet, $currentSet));
        $samples = array_count_values($openingSet);
        $losses = array_count_values(array_diff_key($openingSet, $currentSet));
        $rates = [];
        foreach ($samples as $segment => $count) {
            if ($count >= 10) {
                $rates[$segment] = (($losses[$segment] ?? 0) + 1) / ($count + 2);
            }
        }
        foreach ($currencies as $currency => $totals) {
            $estimate = $totals['floor'];
            foreach ($exposure[$currency] ?? [] as $segment => $amount) {
                if (! isset($rates[$segment])) {
                    $estimate = null;
                    break;
                }
                $estimate += $amount * (1 - $rates[$segment]);
            }
            $currencies[$currency]['forecast'] = $estimate === null ? null : (int) round($estimate);
        }
        $lifetime = DB::table('workspace_billing_events as e')
            ->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')
            ->whereIn('s.workspace_id', array_column($upcoming, 'workspace'))
            ->where('e.type', 'paid')->where('e.occurred_at', '<=', $today)
            ->groupBy('s.workspace_id', 'e.currency')
            ->selectRaw('s.workspace_id,e.currency,sum(e.amount) as gross')->get()->groupBy('workspace_id');
        foreach ($upcoming as $index => $item) {
            $upcoming[$index]['lifetime'] = $lifetime->get($item['workspace'])?->pluck('gross', 'currency')->all() ?? [];
            $upcoming[$index]['risk'] = $rates[$item['segment']] ?? null;
        }
        [$trials,$converted] = $this->trialConversion($today);

        $cohorts = $this->cohorts($now, $currentSet);

        return compact('cohorts', 'currencies', 'opening', 'lost', 'trials', 'converted', 'upcoming', 'watchCount');
    }

    /** @param array<int,true> $current */
    private function cohorts(CarbonImmutable $now, array $current): array
    {
        $start = $now->startOfMonth()->subMonths(5);
        $cohorts = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $cohorts[$start->addMonths($offset)->format('Y-m')] = ['joined' => 0, 'retained' => 0];
        }
        $first = DB::table('workspace_billing_events as e')->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')
            ->where('e.type', 'paid')->where('e.occurred_at', '<=', $now)->groupBy('s.workspace_id')
            ->selectRaw('s.workspace_id,min(e.occurred_at) as first_paid')->havingRaw('min(e.occurred_at) >= ?', [$start])->cursor();
        foreach ($first as $row) {
            $month = substr($row->first_paid, 0, 7);
            $cohorts[$month]['joined']++;
            if (isset($current[$row->workspace_id])) {
                $cohorts[$month]['retained']++;
            }
        }

        return $cohorts;
    }

    /** @return array{int,int} */
    private function trialConversion(string $today): array
    {
        $primary = DB::table('workspaces')->selectRaw('owner_id,min(id) as home')->groupBy('owner_id');
        $payments = DB::table('workspace_subscriptions as s')->join('workspace_billing_events as e', 's.id', '=', 'e.subscription_id')
            ->where('e.type', 'paid')->groupBy('s.workspace_id')->selectRaw('s.workspace_id,min(e.occurred_at) as first_paid');
        $owners = DB::table('users as u')->leftJoinSub($primary, 'p', 'p.owner_id', '=', 'u.id')
            ->leftJoinSub($payments, 'b', 'b.workspace_id', '=', 'p.home')->where('u.trial_ends_at', '<=', $today)
            ->select('u.trial_ends_at', 'b.first_paid')->cursor();
        $total = $converted = 0;
        foreach ($owners as $owner) {
            $total++;
            if ($owner->first_paid && $owner->first_paid <= $owner->trial_ends_at && $owner->first_paid >= CarbonImmutable::parse($owner->trial_ends_at, 'UTC')->subDays(14)->toDateTimeString()) {
                $converted++;
            }
        }

        return [$total, $converted];
    }
}
