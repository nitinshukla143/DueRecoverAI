<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HostedPayment
{
    public static function open(object $order, bool $credits): string
    {
        $group = $credits ? 'billing' : 'collections';
        $label = $credits ? $order->units.' '.ucfirst($order->channel).' credits' : 'Invoice payment';
        $stripe = $order->provider === 'stripe';
        $http = Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
        $return = rtrim(config('app.url'), '/').route($credits ? 'credits' : 'portal.return', [], false);
        try {
            $response = $stripe
                ? $http->asForm()->withToken(config($group.'.stripe.secret'))->withHeaders(['Idempotency-Key' => $order->reference])
                    ->post('https://api.stripe.com/v1/checkout/sessions', [
                        'mode' => 'payment', 'payment_method_types' => ['card'], 'client_reference_id' => $order->reference,
                        'success_url' => $return, 'cancel_url' => $return, 'expires_at' => $order->expires_at->timestamp,
                        'adaptive_pricing' => ['enabled' => 'false'],
                        'line_items' => [['quantity' => 1, 'price_data' => ['product_data' => ['name' => $label],
                            'unit_amount' => $order->amount, 'currency' => strtolower($order->currency)]]],
                    ])
                : $http->withBasicAuth(config($group.'.razorpay.key'), config($group.'.razorpay.secret'))
                    ->post('https://api.razorpay.com/v1/payment_links', [
                        'amount' => $order->amount, 'currency' => 'INR', 'accept_partial' => false, 'reference_id' => $order->reference,
                        'expire_by' => $order->expires_at->timestamp, 'description' => $label,
                        'callback_url' => $return, 'callback_method' => 'get', 'notify' => ['sms' => false, 'email' => false], 'reminder_enable' => false,
                    ]);
        } catch (ConnectionException) {
            $response = null;
        }
        $id = $response?->json('id');
        $url = $response?->json($stripe ? 'url' : 'short_url');
        $query = DB::table($credits ? 'credit_orders' : 'invoice_checkouts')->where('reference', $order->reference)->where('status', 'opening');
        if (! $response?->successful() || ! is_string($id) || ! is_string($url)
            || ! preg_match($stripe ? '~^https://checkout\.stripe\.com/~' : '~^https://(rzp\.io|rzp\.me|razorpay\.com)/~', $url)
            || ! preg_match($stripe ? '/^cs_[A-Za-z0-9_]+$/D' : '/^plink_[A-Za-z0-9]+$/D', $id)
            || $response->json($stripe ? 'amount_total' : 'amount') !== $order->amount
            || $response->json('currency') !== ($stripe ? strtolower($order->currency) : 'INR')
            || $response->json($stripe ? 'client_reference_id' : 'reference_id') !== $order->reference) {
            $rejected = in_array($response?->status(), [400, 401, 403, 422], true);
            $query->update(['status' => $rejected ? 'rejected' : 'unknown', 'updated_at' => now()]);
            throw ValidationException::withMessages(['provider' => $rejected ? 'The provider declined this checkout. Check the amount or contact the business.' : 'Checkout could not be confirmed. Refresh the invoice and check your payment before retrying.']);
        }
        abort_unless($query->update(['provider_id' => $id, 'checkout_url' => $url, 'status' => 'pending', 'updated_at' => now()]), 409);

        return $url;
    }

    public static function parse(array $event, string $provider, bool $credits): ?array
    {
        $group = $credits ? 'billing' : 'collections';

        return $provider === 'stripe' ? self::stripe($event, $group) : self::razorpay($event, $group);
    }

    private static function stripe(array $event, string $group): ?array
    {
        if (! in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return null;
        }
        $session = $event['data']['object'] ?? [];
        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }
        $key = config($group.'.stripe.secret');
        abort_unless(filled($key) && ($event['livemode'] ?? null) === Str::startsWith($key, ['sk_live_', 'rk_live_'])
            && Str::startsWith($session['id'] ?? '', 'cs_') && Str::startsWith($session['payment_intent'] ?? '', 'pi_'), 400);

        return ['reference' => $session['client_reference_id'] ?? null, 'id' => $session['id'], 'payment' => $session['payment_intent'],
            'amount' => $session['amount_total'] ?? null, 'currency' => strtoupper($session['currency'] ?? '')];
    }

    private static function razorpay(array $event, string $group): ?array
    {
        if (($event['event'] ?? null) !== 'payment_link.paid') {
            return null;
        }
        $link = $event['payload']['payment_link']['entity'] ?? [];
        $payment = $event['payload']['payment']['entity'] ?? [];
        abort_unless(filled(config($group.'.razorpay.account')) && ($event['account_id'] ?? null) === config($group.'.razorpay.account')
            && ($link['status'] ?? null) === 'paid' && ($payment['status'] ?? null) === 'captured' && ($payment['captured'] ?? false) === true
            && ($payment['amount_refunded'] ?? 0) === 0 && ($link['currency'] ?? null) === 'INR' && ($payment['currency'] ?? null) === 'INR'
            && ($link['amount_paid'] ?? null) === ($payment['amount'] ?? null) && ($link['amount'] ?? null) === ($payment['amount'] ?? null)
            && Str::startsWith($link['id'] ?? '', 'plink_') && Str::startsWith($payment['id'] ?? '', 'pay_'), 400);

        return ['reference' => $link['reference_id'] ?? null, 'id' => $link['id'], 'payment' => $payment['id'], 'amount' => $payment['amount'], 'currency' => 'INR'];
    }
}
