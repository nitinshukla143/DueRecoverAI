<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Subscriptions
{
    public static function active(): Builder
    {
        return DB::table('workspace_subscriptions')->whereIn('status', ['active', 'completed'])->where('paid_until', '>', now());
    }

    public static function current(int $workspace): ?object
    {
        return self::active()->where('workspace_id', $workspace)->orderByDesc('id')->first();
    }

    public static function renewal(int $workspace): ?object
    {
        return DB::table('workspace_subscriptions')->where('workspace_id', $workspace)
            ->where(function (Builder $query) {
                $query->whereIn('status', ['active', 'awaiting'])->orWhere(function (Builder $completed) {
                    $completed->where('status', 'completed')->where('paid_until', '>', now());
                });
            })->latest('id')->first();
    }

    public static function pending(int $workspace): ?object
    {
        return DB::table('workspace_subscriptions')->where('workspace_id', $workspace)
            ->where('status', 'pending')->where('expires_at', '>', now())->latest('id')->first();
    }

    public static function usage(object $workspace, string $resource): int
    {
        $table = match ($resource) {
            'customers' => 'workspace_customers','invoices' => 'workspace_invoices','ai' => 'workspace_ai_usage',
        };
        $query = DB::table($table)->where('workspace_id', $workspace->id);
        if ($resource !== 'customers') {
            $start = now($workspace->timezone)->startOfMonth();
            $query->where('created_at', '>=', $start->copy()->utc())->where('created_at', '<', $start->copy()->addMonth()->utc());
        }

        return $query->count();
    }

    public static function check(object $workspace, string $resource, int $adding = 1): void
    {
        $plan = Agency::effectivePlan($workspace);
        $limit = config("billing.plans.$plan.$resource");
        if (self::usage($workspace, $resource) + $adding > $limit) {
            $label = ['customers' => 'customer', 'invoices' => 'monthly invoice', 'ai' => 'monthly AI request'][$resource];
            throw ValidationException::withMessages(['plan' => "Your $plan plan would exceed its $label limit ($limit). Review Billing for options."]);
        }
    }

    public static function lock(int $workspace): void
    {
        DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
    }

    public static function reserveAI(object $workspace): int
    {
        return DB::transaction(function () use ($workspace): int {
            self::lock($workspace->id);
            self::check($workspace, 'ai');

            return DB::table('workspace_ai_usage')->insertGetId(['workspace_id' => $workspace->id, 'created_at' => now()]);
        });
    }
}
