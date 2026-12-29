<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionReview
{
    public function __construct(private BillingGateway $gateway) {}

    public function refresh(int $workspace): string
    {
        $order = Subscriptions::renewal($workspace);
        if (! $order || ! preg_match('/^sub_[a-zA-Z0-9]+$/D', (string) $order->provider_id) || ! BillingGateway::configured($order->provider, $order->plan, $order->cycle)) {
            throw ValidationException::withMessages(['billing' => 'No linked subscription is ready for a status check.']);
        }
        $status = $this->gateway->status($order);
        $ended = $order->provider === 'stripe' ? ['canceled', 'incomplete_expired'] : ['cancelled', 'expired', 'completed'];
        if (! in_array($status, $ended, true)) {
            return 'Provider status · '.$status.'. Access requires a verified payment. Contact support if a receipt is missing.';
        }

        return DB::transaction(function () use ($workspace, $order): string {
            Subscriptions::lock($workspace);
            $fresh = Subscriptions::renewal($workspace);
            if (! $fresh || $fresh->id !== $order->id || $fresh->provider_id !== $order->provider_id || $fresh->paid_until !== $order->paid_until || $fresh->status !== $order->status) {
                return 'Subscription changed during review. Refresh Billing.';
            }
            $paid = filled($fresh->paid_until) && $fresh->paid_until > now()->toDateTimeString();
            DB::table('workspace_subscriptions')->where('id', $fresh->id)->update(['status' => $paid ? 'completed' : 'ended', 'cancel_requested' => true, 'updated_at' => now()]);

            return $paid ? 'Renewal ended. Paid access continues to the end of your period.' : 'Provider confirmed this subscription ended. You can choose a new plan.';
        });
    }
}
