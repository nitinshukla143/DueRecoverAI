<?php

namespace App\Services;

use App\Jobs\SendRetention;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Retention
{
    public const Messages = [
        'midtrial' => 'Try a complete follow-up before your trial ends. Add a customer, create an invoice and preview a reminder. Compare your usage with plan limits in Billing. No automatic charge will be made.',
        'trial' => 'Your Professional trial ends within three days. Review your limits and choose a plan if you want to continue. No automatic charge will be made.',
        'failed' => 'Your subscription payment failed. Review your billing status and check the payment method with your provider before starting another checkout.',
        'winback' => 'Your paid coverage has ended. Review available plans if you would like to restart your subscription.',
    ];

    /** @param array{customers:int,invoices:int,ai:int} $usage */
    public static function fit(string $plan, array $usage, bool $trial): ?string
    {
        $plans = config('billing.plans');
        if (isset($plans[$plan]['workspaces'])) {
            return null;
        }
        foreach ($plans as $key => $limits) {
            if (isset($limits['workspaces'])) {
                continue;
            }
            foreach ($usage as $resource => $count) {
                if ($count * 5 >= $limits[$resource] * 4) {
                    continue 2;
                }
            }
            if ($trial || $limits['usd'] > $plans[$plan]['usd']) {
                return $key;
            }

            return null;
        }

        return null;
    }

    public static function recipient(int $owner, string $email): string
    {
        return hash_hmac('sha256', $owner.'|'.$email, config('app.key'));
    }

    public static function live(): bool
    {
        return config('billing.retention.live') === true && config('mail.default') === 'smtp' && (app()->runningUnitTests() || (app()->isProduction() && str_starts_with(config('app.url'), 'https://')));
    }

    public static function failure(?object $order): ?object
    {
        if (! $order || $order->cancel_requested || $order->status === 'completed') {
            return null;
        }
        $event = DB::table('workspace_billing_events')->where('subscription_id', $order->id)->whereIn('type', ['paid', 'failed'])->latest('occurred_at')->latest('id')->first();

        return $event?->type === 'failed' ? $event : null;
    }

    public function candidate(int $id): ?object
    {
        $w = DB::table('workspaces as w')->join('users as u', 'u.id', '=', 'w.owner_id')
            ->where('w.id', $id)->whereNotNull('w.retention_opted_at')->whereNotNull('u.email_verified_at')
            ->select('w.id', 'w.owner_id', 'w.name', 'w.retention_recipient', 'u.email', 'u.trial_ends_at')->first();
        if (! $w || $w->retention_recipient !== self::recipient($w->owner_id, $w->email) || Subscriptions::pending($id)) {
            return null;
        }
        $sub = Subscriptions::renewal($id);
        if ($sub) {
            $event = self::failure($sub);
            if (! $event || $event->type !== 'failed' || $event->occurred_at < now()->subDays(7)->toDateTimeString() || $event->occurred_at > now()->subHour()->toDateTimeString()) {
                return null;
            }
            $campaign = 'failed';
            $key = $event->id;
        } else {
            $last = DB::table('workspace_subscriptions')->where('workspace_id', $id)->whereNotNull('paid_until')->latest('paid_until')->first();
            if ($last) {
                if ($last->paid_until > now()->subDays(7)->toDateTimeString() || $last->paid_until < now()->subDays(14)->toDateTimeString() || Agency::effectivePlan($w) !== 'free') {
                    return null;
                }
                $campaign = 'winback';
                $key = $last->id;
            } elseif ($w->trial_ends_at > now()->toDateTimeString() && $w->trial_ends_at <= now()->addDays(7)->toDateTimeString() && Agency::primary($w->owner_id) === $id) {
                if ($w->trial_ends_at > now()->addDays(3)->toDateTimeString() && $w->trial_ends_at <= now()->addDays(6)->toDateTimeString()) {
                    return null;
                }
                $campaign = $w->trial_ends_at > now()->addDays(6)->toDateTimeString() ? 'midtrial' : 'trial';
                $key = $w->trial_ends_at;
            } else {
                return null;
            }
        }
        $w->campaign = $campaign;
        $w->occasion = $campaign.'-'.$key;

        return $w;
    }

    public function run(bool $preview): int
    {
        if (! $preview && ! self::live()) {
            return 0;
        }
        $count = 0;
        foreach (DB::table('workspaces')->whereNotNull('retention_opted_at')->select('id')->lazyById(100) as $workspace) {
            $w = $this->candidate($workspace->id);
            if (! $w || DB::table('retention_notices')->where('workspace_id', $workspace->id)->where(function ($query) use ($w): void {
                $query->where('occasion', $w->occasion)->orWhere('created_at', '>', now()->subDays(3));
            })->exists()) {
                continue;
            }
            if ($preview) {
                $count++;

                continue;
            }
            $ref = (string) Str::uuid();
            if (DB::table('retention_notices')->insertOrIgnore(['workspace_id' => $w->id, 'reference' => $ref, 'campaign' => $w->campaign, 'occasion' => $w->occasion, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()])) {
                SendRetention::dispatch($ref);
                $count++;
            }
        }

        return $count;
    }

    public static function bonus(int $workspace, ?string $code): array
    {
        if (blank($code)) {
            return [];
        }
        $units = config('billing.retention.units');
        if (! config('billing.credits.enabled') || ! CommunicationCredits::supported($workspace, 'whatsapp') || $units < 1 || $units > 10000 ||
            ! hash_equals((string) config('billing.retention.code'), $code) ||
            DB::table('workspace_subscriptions')->where('workspace_id', $workspace)->where('bonus_code', $code)->whereNotNull('bonus_at')->exists()) {
            throw ValidationException::withMessages(['coupon' => 'This promotion is unavailable or already redeemed.']);
        }

        return ['bonus_code' => $code, 'bonus_units' => $units];
    }

    public static function award(object $row): void
    {
        if (! $row->bonus_units || $row->bonus_at || DB::table('workspace_subscriptions')->where('workspace_id', $row->workspace_id)->where('bonus_code', $row->bonus_code)->whereNotNull('bonus_at')->exists()) {
            return;
        }
        $key = ['workspace_id' => $row->workspace_id, 'channel' => 'whatsapp'];
        DB::table('credit_wallets')->insertOrIgnore($key);
        DB::table('credit_wallets')->where($key)->increment('balance', $row->bonus_units);
        DB::table('workspace_subscriptions')->where('id', $row->id)->update(['bonus_at' => now()]);
    }
}
