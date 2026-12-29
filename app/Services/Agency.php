<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Agency
{
    public static function primary(int $owner): int
    {
        return (int) DB::table('workspaces')->where('owner_id', $owner)->min('id');
    }

    public static function portfolio(int $owner): array
    {
        $primary = self::primary($owner);
        $plan = Subscriptions::current($primary)?->plan ?? 'free';
        $limit = config("billing.plans.$plan.workspaces", 2);

        return compact('primary', 'plan', 'limit');
    }

    public static function effectivePlan(object $workspace): string
    {
        $direct = Subscriptions::current($workspace->id);
        if ($direct) {
            return $direct->plan;
        }
        if (DB::table('users')->where('id', $workspace->owner_id)->where('trial_ends_at', '>', now())->exists() && self::primary($workspace->owner_id) === $workspace->id && ! DB::table('workspace_subscriptions')->where('workspace_id', $workspace->id)->whereNotNull('paid_until')->exists()) {
            return 'professional';
        }
        $portfolio = self::portfolio($workspace->owner_id);
        if ($portfolio['limit'] <= 2 || DB::table('workspaces')->where('owner_id', $workspace->owner_id)->where('id', '<=', $workspace->id)->count() > $portfolio['limit']) {
            return 'free';
        }

        return $portfolio['plan'];
    }

    public static function validHost(string $host): bool
    {
        return str_contains($host, '.') && ! str_ends_with($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && $host !== self::mainHost();
    }

    public static function mainHost(): string
    {
        return strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
    }

    public static function domains(): array
    {
        $map = [];
        foreach (explode(',', (string) config('billing.domains')) as $pair) {
            [$host,$id] = array_pad(explode(':', strtolower(trim($pair)), 2), 2, '');
            if (self::validHost($host) && ctype_digit($id) && (int) $id > 0) {
                $map[$host] = isset($map[$host]) ? 0 : (int) $id;
            }
        }

        return $map;
    }

    public static function host(object $workspace): ?string
    {
        $domain = $workspace->portal_domain;
        if (! $domain || (self::domains()[$domain] ?? null) !== $workspace->id) {
            return null;
        }
        $portfolio = self::portfolio($workspace->owner_id);

        return $portfolio['limit'] > 2 && DB::table('workspaces')->where('owner_id', $workspace->owner_id)->where('id', '<=', $workspace->id)->count() <= $portfolio['limit'] ? $domain : null;
    }
}
