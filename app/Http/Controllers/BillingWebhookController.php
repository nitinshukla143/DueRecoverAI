<?php

namespace App\Http\Controllers;

use App\Services\Subscriptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BillingWebhookController extends Controller
{
    private function verify(Request $request, string $provider): void
    {
        $secret = config("billing.$provider.webhook");
        abort_unless(filled($secret), 503);
        $raw = $request->getContent();
        if ($provider === 'razorpay') {
            abort_unless(hash_equals(hash_hmac('sha256', $raw, $secret), (string) $request->header('X-Razorpay-Signature')), 400);

            return;
        }
        $header = (string) $request->header('Stripe-Signature');
        preg_match('/(?:^|,)t=(\d+)(?:,|$)/', $header, $timestamp);
        abort_unless(isset($timestamp[1]) && abs(now()->timestamp - (int) $timestamp[1]) <= 300, 400);
        $expected = hash_hmac('sha256', $timestamp[1].'.'.$raw, $secret);
        foreach (explode(',', $header) as $part) {
            if (hash_equals('v1='.$expected, trim($part))) {
                return;
            }
        }
        abort(400);
    }

    public function __invoke(Request $request, string $provider): Response
    {
        $this->verify($request, $provider);
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event), 400);
        if ($provider === 'stripe' && isset($event['livemode'])) {
            $isLive = str_starts_with((string) config('billing.stripe.secret'), 'sk_live_') || str_starts_with((string) config('billing.stripe.secret'), 'rk_live_');
            abort_unless($event['livemode'] === $isLive, 400);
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
                abort_unless($data['price'] === $row->price_id && $data['currency'] === $currency && is_int($data['amount']) && $data['amount'] > 0
                    && is_int($data['end']) && is_string($data['payment']) && $data['payment'] !== '', 400);
                if ((clone $events)->where('payment_id', $data['payment'])->exists()) {
                    return;
                }
                $until = Carbon::createFromTimestampUTC($data['end'])->toDateTimeString();
                if ($row->status !== 'ended' && (! $row->paid_until || $until > $row->paid_until)) {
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
            DB::table('workspace_billing_events')->insert([
                'subscription_id' => $row->id, 'provider' => $provider, 'event_id' => $eventId, 'type' => $type,
                'payment_id' => $data['payment'] ?? null, 'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
                'occurred_at' => Carbon::createFromTimestampUTC($created), 'created_at' => now(), 'updated_at' => now(),
            ]);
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
            return $result + ['type' => 'failed'];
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
