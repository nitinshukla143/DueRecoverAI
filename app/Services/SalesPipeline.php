<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesPipeline
{
    public const Stages = ['new' => 'New', 'qualified' => 'Qualified', 'proposal' => 'Proposal', 'won' => 'Paid', 'lost' => 'Closed'];

    public static function payments(): Builder
    {
        return DB::table('workspace_billing_events as e')->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')
            ->join('workspaces as w', 'w.id', '=', 's.workspace_id')->where('e.type', 'paid')->where('e.amount', '>', 0)->where('e.occurred_at', '<=', now())
            ->groupBy('w.owner_id')->selectRaw('w.owner_id,min(e.occurred_at) as first_paid');
    }

    public static function leads(): Builder
    {
        return DB::table('sales_leads as l')->leftJoinSub(self::payments(), 'p', 'p.owner_id', '=', 'l.user_id')
            ->select('l.*', 'p.first_paid')->selectRaw("case when p.first_paid >= l.created_at then 'won' when p.first_paid is not null then 'existing' else l.stage end as outcome");
    }

    public static function live(): bool
    {
        return config('billing.sales_email') === true && config('mail.default') === 'smtp' && (app()->runningUnitTests() || (app()->isProduction() && str_starts_with(config('app.url'), 'https://')));
    }

    /** @return array{counts:array<string,int>,examples:int,scores:array<string,int>} */
    public static function summary(): array
    {
        $counts = array_fill_keys(array_keys(self::Stages), 0);
        $groups = DB::query()->fromSub(self::leads(), 'pipeline')->where('outcome', '!=', 'existing')
            ->groupBy('outcome', 'plan', 'timeline')->selectRaw('outcome,plan,timeline,count(*) as total')->get();
        $features = [];
        foreach ($groups as $group) {
            $counts[$group->outcome] += $group->total;
            foreach ([$group->plan, $group->timeline] as $feature) {
                $features[$group->outcome][$feature] = ($features[$group->outcome][$feature] ?? 0) + $group->total;
            }
        }
        $examples = $counts['won'] + $counts['lost'];
        $scores = [];
        $plans = array_diff(array_keys(config('billing.plans')), ['free']);
        if ($examples >= 20 && min($counts['won'], $counts['lost']) >= 5) {
            $weight = [];
            foreach ($plans as $plan) {
                foreach (['now', 'month', 'later'] as $timeline) {
                    foreach (['won', 'lost'] as $class) {
                        $size = $counts[$class];
                        $weight[$class] = $size * (1 + ($features[$class][$plan] ?? 0)) / ($size + count($plans)) * (1 + ($features[$class][$timeline] ?? 0)) / ($size + 3);
                    }
                    $scores[$plan.'.'.$timeline] = (int) round(100 * $weight['won'] / array_sum($weight));
                }
            }
        }

        return compact('counts', 'examples', 'scores');
    }
}
