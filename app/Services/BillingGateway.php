<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class BillingGateway
{
    public static function price(string $provider, string $plan, string $cycle): ?string
    {
        $catalog = $cycle === 'annual' ? 'annual' : 'prices';

        return config("billing.$provider.$catalog.$plan");
    }

    public static function configured(string $provider, string $plan, string $cycle = 'monthly'): bool
    {
        $config = config("billing.$provider");

        return filled($config['secret']) && filled($config['webhook']) && filled(self::price($provider, $plan, $cycle))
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

    public function matchesPrice(string $provider, string $plan, string $priceId, bool $requireLive = false, string $cycle = 'monthly'): bool
    {
        $stripe = $provider === 'stripe';
        $path = ($stripe ? 'prices/' : 'plans/').rawurlencode($priceId);
        try {
            $response = $this->client($provider)->get($path);
        } catch (ConnectionException) {
            $response = null;
        }
        $key = $stripe ? 'usd' : 'inr';
        $expected = config("billing.plans.$plan.$key") * 100 * ($cycle === 'annual' ? 12 : 1);
        $period = $cycle === 'annual' ? ($stripe ? 'year' : 'yearly') : ($stripe ? 'month' : 'monthly');

        return $response?->successful() && $response->json('id') === $priceId
            && $response->json($stripe ? 'unit_amount' : 'item.amount') === $expected
            && $response->json($stripe ? 'currency' : 'item.currency') === ($stripe ? 'usd' : 'INR')
            && $response->json($stripe ? 'recurring.interval' : 'period') === $period
            && $response->json($stripe ? 'recurring.interval_count' : 'interval') === 1
            && (! $stripe || $response->json('active') === true)
            && (! $stripe || ! $requireLive || $response->json('livemode') === true);
    }

    private function verifyPrice(object $order): void
    {
        if (! $this->matchesPrice($order->provider, $order->plan, $order->price_id, false, $order->cycle)) {
            DB::table('workspace_subscriptions')->where('id', $order->id)->where('status', 'pending')
                ->update(['status' => 'rejected', 'updated_at' => now()]);
            throw ValidationException::withMessages(['billing' => 'The provider could not verify this recurring price. No checkout was created.']);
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
                'plan_id' => $order->price_id, 'total_count' => $order->cycle === 'annual' ? 10 : 120, 'quantity' => 1, 'customer_notify' => 0,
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

    public function status(object $order): string
    {
        return $this->subscription($order)['status'];
    }

    private function subscription(object $order): array
    {
        try {
            $response = $this->client($order->provider)->get('subscriptions/'.$order->provider_id);
        } catch (ConnectionException) {
            $this->failed();
        }
        $stripe = $order->provider === 'stripe';
        $status = $response->json('status');
        if (! $response->successful() || $response->json('id') !== $order->provider_id ||
            $response->json($stripe ? 'metadata.billing_ref' : 'notes.billing_ref') !== $order->reference ||
            ($stripe && $response->json('livemode') !== (bool) preg_match('/^(sk|rk)_live_/', config('billing.stripe.secret'))) ||
            ! is_string($status) || ! preg_match('/^[a-z_]{1,40}$/D', $status)) {
            $this->failed();
        }

        return $response->json();
    }

    public function change(object $order, string $plan, string $price): void
    {
        $stripe = $order->provider === 'stripe';
        $sub = $this->subscription($order);
        $item = data_get($sub, 'items.data.0');
        $current = $stripe ? data_get($item, 'price.id') : ($sub['plan_id'] ?? null);
        if ($sub['status'] !== 'active' || $current !== $order->price_id || $price === $current ||
            ($stripe && (count(data_get($sub, 'items.data', [])) !== 1 || empty($item['id']) || ($item['quantity'] ?? 0) !== 1 || ! empty($sub['schedule']) || ! empty($sub['cancel_at_period_end']) || ! empty($sub['pending_update']))) ||
            (! $stripe && (! empty($sub['has_scheduled_changes']) || ($sub['quantity'] ?? 0) !== 1)) ||
            ! $this->matchesPrice($order->provider, $plan, $price, false, $order->cycle)) {
            throw ValidationException::withMessages(['billing' => 'Check the active subscription, quantity and target price before changing plans.']);
        }
        $reserved = DB::table('workspace_subscriptions')->where('id', $order->id)->whereNull('next_price')->where('status', 'active')->where('cancel_requested', false)->where('paid_until', $order->paid_until)->where('paid_until', '>', now()->addHour())->where('price_id', $order->price_id)->update(['next_plan' => $plan, 'next_price' => $price, 'change_state' => 'unconfirmed', 'updated_at' => now()]);
        if (! $reserved) {
            throw ValidationException::withMessages(['billing' => 'Subscription changed or renewal is within one hour. Refresh Billing.']);
        }
        $client = $this->client($order->provider);
        $path = 'subscriptions/'.$order->provider_id;
        try {
            $result = $stripe ? $client->withHeaders(['Idempotency-Key' => $order->reference.'-'.$order->paid_until.'-'.$plan])->post($path, [
                'items' => [['id' => $item['id'], 'price' => $price, 'quantity' => 1]], 'proration_behavior' => 'none', 'billing_cycle_anchor' => 'unchanged', 'payment_behavior' => 'error_if_incomplete',
            ]) : $client->patch($path, ['plan_id' => $price, 'schedule_change_at' => 'cycle_end', 'customer_notify' => 0]);
        } catch (ConnectionException) {
            $this->failed();
        }
        if (! $result->successful() || $result->json('id') !== $order->provider_id || ($stripe ? $result->json('items.data.0.price.id') !== $price : $result->json('has_scheduled_changes') !== true)) {
            $this->failed();
        }
        DB::table('workspace_subscriptions')->where('id', $order->id)->where('next_price', $price)->update(['change_state' => 'scheduled', 'updated_at' => now()]);
    }

    public function recoveryUrl(object $order, string $invoice): string
    {
        if (! preg_match('/^in_[A-Za-z0-9_]{1,96}$/D', $invoice) || ! filled(config('billing.stripe.secret')) || ! filled($order->provider_id)) {
            $this->failed();
        }
        try {
            $response = $this->client('stripe')->get('invoices/'.$invoice);
        } catch (ConnectionException) {
            $this->failed();
        }
        $url = $response->json('hosted_invoice_url');
        $sub = $response->json('parent.subscription_details.subscription') ?? $response->json('subscription');
        if (! $response->successful() || $response->json('id') !== $invoice || $sub !== $order->provider_id ||
            $response->json('livemode') !== (bool) preg_match('/^(sk|rk)_live_/', config('billing.stripe.secret')) ||
            $response->json('status') !== 'open' || ! is_string($url) || ! str_starts_with($url, 'https://invoice.stripe.com/')) {
            throw ValidationException::withMessages(['billing' => 'This invoice is no longer available for payment. Refresh Billing or contact support.']);
        }

        return $url;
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
