<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class BillingGateway
{
    public static function configured(string $provider, string $plan): bool
    {
        $config = config("billing.$provider");

        return filled($config['secret']) && filled($config['webhook']) && filled($config['prices'][$plan] ?? null)
            && ($provider === 'stripe' || filled($config['key']));
    }

    private function client(string $provider): PendingRequest
    {
        $http = Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();

        return $provider === 'stripe'
            ? $http->asForm()->withToken(config('billing.stripe.secret'))->baseUrl('https://api.stripe.com/v1')
            : $http->withBasicAuth(config('billing.razorpay.key'), config('billing.razorpay.secret'))->baseUrl('https://api.razorpay.com/v1');
    }

    private function failed(): never
    {
        throw ValidationException::withMessages(['billing' => 'Billing provider did not confirm this request. Check the provider account before retrying.']);
    }

    public function matchesPrice(string $provider, string $plan, string $priceId, bool $requireLive = false): bool
    {
        $stripe = $provider === 'stripe';
        $path = ($stripe ? 'prices/' : 'plans/').rawurlencode($priceId);
        try {
            $response = $this->client($provider)->get($path);
        } catch (ConnectionException) {
            $response = null;
        }
        $key = $stripe ? 'usd' : 'inr';
        $expected = config("billing.plans.$plan.$key") * 100;

        return $response?->successful() && $response->json('id') === $priceId
            && $response->json($stripe ? 'unit_amount' : 'item.amount') === $expected
            && $response->json($stripe ? 'currency' : 'item.currency') === ($stripe ? 'usd' : 'INR')
            && $response->json($stripe ? 'recurring.interval' : 'period') === ($stripe ? 'month' : 'monthly')
            && $response->json($stripe ? 'recurring.interval_count' : 'interval') === 1
            && (! $stripe || $response->json('active') === true)
            && (! $stripe || ! $requireLive || $response->json('livemode') === true);
    }

    private function verifyPrice(object $order): void
    {
        if (! $this->matchesPrice($order->provider, $order->plan, $order->price_id)) {
            DB::table('workspace_subscriptions')->where('id', $order->id)->where('status', 'pending')
                ->update(['status' => 'rejected', 'updated_at' => now()]);
            throw ValidationException::withMessages(['billing' => 'The provider could not verify this monthly price. No checkout was created.']);
        }
    }

    public function checkout(object $order): array
    {
        $this->verifyPrice($order);
        $stripe = $order->provider === 'stripe';
        $client = $this->client($order->provider);
        $return = rtrim(config('app.url'), '/').route('billing', [], false);
        try {
            $response = $stripe ? $client->withHeaders(['Idempotency-Key' => $order->reference])->post('checkout/sessions', [
                'mode' => 'subscription', 'adaptive_pricing' => ['enabled' => 'false'], 'success_url' => $return, 'cancel_url' => $return,
                'line_items' => [['price' => $order->price_id, 'quantity' => 1]],
                'client_reference_id' => $order->reference, 'subscription_data' => ['metadata' => ['billing_ref' => $order->reference]],
                'expires_at' => strtotime($order->expires_at.' UTC'),
            ]) : $client->post('subscriptions', [
                'plan_id' => $order->price_id, 'total_count' => 120, 'quantity' => 1, 'customer_notify' => 0,
                'expire_by' => strtotime($order->expires_at.' UTC'), 'notes' => ['billing_ref' => $order->reference],
            ]);
        } catch (ConnectionException) {
            $this->failed();
        }
        if ($response->clientError() && ! in_array($response->status(), [408, 409, 429], true)) {
            DB::table('workspace_subscriptions')->where('id', $order->id)->where('status', 'pending')
                ->update(['status' => 'rejected', 'updated_at' => now()]);
            throw ValidationException::withMessages(['billing' => 'Checkout was rejected. Check the configured provider and plan before retrying.']);
        }
        $url = $response->json($stripe ? 'url' : 'short_url');
        $id = $response->json('id');
        if (! $response->successful() || ! is_string($url) || ! is_string($id) ||
            ! preg_match($stripe ? '~^https://checkout\.stripe\.com/~' : '~^https://(rzp\.io|razorpay\.com|rzp\.me)/~', $url)
            || ! preg_match($stripe ? '/^cs_[a-zA-Z0-9_]+$/D' : '/^sub_[A-Za-z0-9]+$/D', $id)) {
            $this->failed();
        }

        return ['checkout_url' => $url, 'provider_id' => $stripe ? null : $id];
    }

    public function cancel(object $order): void
    {
        if (! filled(config("billing.{$order->provider}.secret")) || ($order->provider === 'razorpay' && ! filled(config('billing.razorpay.key')))) {
            $this->failed();
        }
        $client = $this->client($order->provider);
        $path = 'subscriptions/'.rawurlencode($order->provider_id);
        try {
            $response = $order->provider === 'stripe'
                ? $client->post($path, ['cancel_at_period_end' => 'true'])
                : $client->post($path.'/cancel', ['cancel_at_cycle_end' => true]);
        } catch (ConnectionException) {
            $this->failed();
        }
        if (! $response->successful() || $response->json('id') !== $order->provider_id ||
            ($order->provider === 'stripe' && $response->json('cancel_at_period_end') !== true)) {
            $this->failed();
        }
    }
}
