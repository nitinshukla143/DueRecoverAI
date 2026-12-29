<?php

namespace App\Http\Controllers;

use App\Services\Affiliates;
use App\Services\CommunicationCredits;
use App\Services\Retention;
use App\Services\Subscriptions;
use App\Services\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BillingWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider): Response
    {
        WebhookSignature::verify($request, $provider, config("billing.$provider.webhook"));
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event), 400);
        if ($provider === 'stripe' && isset($event['livemode'])) {
            $isLive = str_starts_with((string) config('billing.stripe.secret'), 'sk_live_') || str_starts_with((string) config('billing.stripe.secret'), 'rk_live_');
            abort_unless($event['livemode'] === $isLive, 400);
        }
        if (($provider === 'stripe' && data_get($event, 'data.object.mode') === 'payment') || ($provider === 'razorpay' && ($event['event'] ?? null) === 'payment_link.paid')) {
            CommunicationCredits::receive($event, $provider);

            return response()->noContent();
        }
        $data = $provider === 'stripe' ? $this->stripe($event) : $this->razorpay($event);
        if (! $data) {
            return response()->noContent();
        }
        $eventId = $provider === 'stripe' ? ($event['id'] ?? null) : hash('sha256', $request->getContent());
        $created = $event[$provider === 'stripe' ? 'created' : 'created_at'] ?? null;
        abort_unless(is_string($eventId) && $eventId !== '' && is_int($created) && is_string($data['id']) && str_starts_with($data['id'], 'sub_'), 400);
        $query = DB::table('workspace_subscriptions')->where('provider', $provider);
        $order = filled($data['reference'])
            ? $query->where('reference', $data['reference'])->first()
            : $query->where('provider_id', $data['id'])->first();
        if (! $order && filled($data['reference'])) {
            $order = DB::table('workspace_subscriptions')->where('provider', $provider)->where('provider_id', $data['id'])->first();
        }
        if (! $order) {
            return response()->noContent();
        }
        DB::transaction(function () use ($order, $data, $provider, $eventId, $created) {
            Subscriptions::lock($order->workspace_id);
            $row = DB::table('workspace_subscriptions')->where('id', $order->id)->lockForUpdate()->first();
            abort_if($row->provider_id && $row->provider_id !== $data['id'], 400);
            $events = DB::table('workspace_billing_events')->where('provider', $provider);
            if ((clone $events)->where('event_id', $eventId)->exists()) {
                return;
            }
            $type = $data['type'];
            $changes = ['provider_id' => $data['id'], 'updated_at' => now(), 'checkout_url' => null];
            if ($type === 'paid') {
                $currency = $provider === 'stripe' ? 'USD' : 'INR';
                $changing = $row->next_price !== null && $data['price'] === $row->next_price;
                $target = $changing ? $row->next_plan : $row->plan;
                $expected = config('billing.plans.'.$target.'.'.strtolower($currency)) * 100 * ($row->cycle === 'annual' ? 12 : 1);
                abort_unless(($changing || $data['price'] === $row->price_id) && $data['amount'] === $expected && $data['currency'] === $currency && is_int($data['amount']) && $data['amount'] > 0
                    && is_int($data['end']) && is_string($data['payment']) && $data['payment'] !== '', 400);
                if ((clone $events)->where('payment_id', $data['payment'])->exists()) {
                    return;
                }
                $until = Carbon::createFromTimestampUTC($data['end'])->toDateTimeString();
                if ($row->status !== 'ended' && (! $row->paid_until || $until > $row->paid_until)) {
                    if ($changing) {
                        DB::table('workspace_billing_events')->where('subscription_id', $row->id)->whereNull('event_plan')->update(['event_plan' => $row->plan]);
                        $changes += ['plan' => $row->next_plan, 'price_id' => $row->next_price, 'next_plan' => null, 'next_price' => null, 'change_state' => null];
                    }
                    if ($until > now()->toDateTimeString()) {
                        Retention::award($row);
                    }
                    $changes['paid_until'] = $until;
                    $changes['status'] = $row->status === 'completed' ? 'completed' : 'active';
                }
            } elseif ($type === 'completed' && $row->status !== 'ended') {
                $changes['status'] = 'completed';
                $changes['cancel_requested'] = true;
            } elseif ($type === 'ended') {
                $changes['status'] = 'ended';
            } elseif ($row->status === 'pending') {
                $changes['status'] = 'awaiting';
            }
            DB::table('workspace_subscriptions')->where('id', $row->id)->update($changes);
            $billingEvent = DB::table('workspace_billing_events')->insertGetId([
                'event_plan' => $changes['plan'] ?? $row->plan, 'subscription_id' => $row->id, 'provider' => $provider, 'event_id' => $eventId, 'type' => $type,
                'failed_invoice' => $data['failed_invoice'] ?? null, 'payment_id' => $data['payment'] ?? null, 'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
                'occurred_at' => Carbon::createFromTimestampUTC($created), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($type === 'paid' && isset($changes['paid_until']) && $changes['paid_until'] > now()->toDateTimeString()) {
                Affiliates::convert($row->workspace_id, $billingEvent, $currency, $data['amount']);
            }
        });

        return response()->noContent();
    }

    private function stripe(array $event): ?array
    {
        $object = data_get($event, 'data.object', []);
        $type = $event['type'] ?? '';
        if ($type === 'customer.subscription.deleted') {
            return ['type' => 'ended', 'id' => $object['id'] ?? null, 'reference' => data_get($object, 'metadata.billing_ref')];
        }
        if ($type === 'checkout.session.completed' && ($object['mode'] ?? null) === 'subscription') {
            return ['type' => 'checkout', 'id' => $object['subscription'] ?? null, 'reference' => $object['client_reference_id'] ?? null];
        }
        if (! in_array($type, ['invoice.paid', 'invoice.payment_failed'], true)) {
            return null;
        }
        $details = data_get($object, 'parent.subscription_details', $object['subscription_details'] ?? []);
        $line = data_get($object, 'lines.data.0', []);
        $result = ['id' => $details['subscription'] ?? $object['subscription'] ?? null, 'reference' => data_get($details, 'metadata.billing_ref')];
        if (! $result['id']) {
            return null;
        }
        if ($type === 'invoice.payment_failed') {
            return $result + ['type' => 'failed', 'failed_invoice' => $object['id'] ?? null];
        }
        abort_unless(($object['status'] ?? null) === 'paid', 400);

        return $result + ['type' => 'paid', 'payment' => $object['id'] ?? null, 'amount' => $object['amount_paid'] ?? null,
            'currency' => strtoupper($object['currency'] ?? ''), 'end' => data_get($line, 'period.end'),
            'price' => data_get($line, 'pricing.price_details.price', data_get($line, 'price.id'))];
    }

    private function razorpay(array $event): ?array
    {
        $type = match ($event['event'] ?? '') {
            'subscription.charged' => 'paid','subscription.halted','subscription.pending' => 'failed',
            'subscription.completed' => 'completed','subscription.cancelled','subscription.expired' => 'ended',
            'subscription.authenticated','subscription.activated' => 'checkout',default => null,
        };
        if (! $type) {
            return null;
        }
        $sub = data_get($event, 'payload.subscription.entity', []);
        $result = ['type' => $type, 'id' => $sub['id'] ?? null, 'reference' => data_get($sub, 'notes.billing_ref')];
        if ($type !== 'paid') {
            return $result;
        }
        $payment = data_get($event, 'payload.payment.entity', []);
        abort_unless(($payment['status'] ?? null) === 'captured', 400);

        return $result + ['payment' => $payment['id'] ?? null, 'amount' => $payment['amount'] ?? null,
            'currency' => $payment['currency'] ?? null, 'end' => $sub['current_end'] ?? null, 'price' => $sub['plan_id'] ?? null];
    }
}
