<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Affiliates
{
    public static function attribute(User $new, ?array $link): void
    {
        if (! $link || $link['until'] < now()->timestamp || $new->referral !== $link['code']) {
            return;
        }
        $partner = DB::table('affiliates')->where('code', $link['code'])->where('status', 'active')->lockForUpdate()->first();
        if (! $partner || $partner->user_id === $new->id) {
            return;
        }
        $owner = User::find($partner->user_id);
        if (! $owner?->hasVerifiedEmail() || strcasecmp($owner->email, $new->email) === 0) {
            return;
        }
        DB::table('affiliate_referrals')->insert(['affiliate_id' => $partner->id, 'user_id' => $new->id, 'rate_bps' => $partner->rate_bps, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Called inside the signed payment transaction after the workspace lock. */
    public static function convert(int $workspace, int $event, string $currency, int $gross): void
    {
        $owner = DB::table('workspaces')->where('id', $workspace)->value('owner_id');
        $referral = DB::table('affiliate_referrals')->where('user_id', $owner)->lockForUpdate()->first();
        if (! $referral || $referral->status !== 'registered') {
            return;
        }
        $amount = intdiv($gross * $referral->rate_bps + 5000, 10000);
        DB::table('affiliate_referrals')->where('id', $referral->id)->update([
            'event_id' => $event, 'currency' => $currency, 'gross' => $gross, 'commission' => $amount,
            'status' => 'held', 'available_at' => now()->addDays(30), 'updated_at' => now(),
        ]);
    }

    public static function log(int $partner, int $actor, string $action, ?int $referral = null, ?string $reason = null): void
    {
        DB::table('affiliate_actions')->insert(['affiliate_id' => $partner, 'actor_id' => $actor, 'action' => $action, 'referral_id' => $referral, 'reason' => $reason, 'created_at' => now()]);
    }

    public function transition(User $actor, int $id, string $action, ?string $proof = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($actor, $id, $action, $proof, $reason): void {
            $query = DB::table('affiliate_referrals')->where('id', $id);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $partner = DB::table('affiliates')->lockForUpdate()->find($row->affiliate_id);
            if ($action === 'requested') {
                abort_unless($partner->user_id === $actor->id, 404);
            } else {
                abort_unless($actor->can('super-admin') && ! in_array($actor->id, [$partner->user_id, $row->user_id], true), 403);
            }
            $allowed = match ($action) {
                'requested' => $row->status === 'held' && $row->available_at <= now()->toDateTimeString(),
                'approved' => $row->status === 'requested',
                'paid' => $row->status === 'approved' && filled($proof),
                'void' => in_array($row->status, ['held', 'requested', 'approved'], true) && filled($reason),
                default => false,
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['payout' => 'Review the hold date and current payout status.']);
            }
            if ($action !== 'void' && ($partner->status !== 'active' || DB::table('users')->whereIn('id', [$partner->user_id, $row->user_id])->whereNotNull('email_verified_at')->count() !== 2)) {
                throw ValidationException::withMessages(['payout' => 'An active partner and two verified accounts are required.']);
            }
            if ($action !== 'void' && ! DB::table('workspace_billing_events as e')->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')->join('workspaces as w', 'w.id', '=', 's.workspace_id')->where('e.id', $row->event_id)->where('w.owner_id', $row->user_id)->where('e.type', 'paid')->where('e.amount', $row->gross)->where('e.currency', $row->currency)->whereNotNull('e.payment_id')->exists()) {
                throw ValidationException::withMessages(['payout' => 'Verify the original subscription payment before continuing.']);
            }
            $updates = ['status' => $action, 'updated_at' => now()];
            if ($action === 'paid') {
                $updates['transfer_reference'] = $proof;
            }
            $query->update($updates);
            self::log($partner->id, $actor->id, $action, $id, $reason);
        }, 3);
    }
}
