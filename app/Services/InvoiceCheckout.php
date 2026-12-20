<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvoiceCheckout
{
    public static function providers(object $invoice): array
    {
        if (app()->environment('demo')) {
            return DB::getDriverName() === 'sqlite' && basename(DB::getDatabaseName()) === 'demo.sqlite'
                ? ['simulation' => 'Simulation'] : [];
        }
        if ((string) $invoice->workspace_id !== (string) config('collections.workspace_id')) {
            return [];
        }
        $providers = [];
        $stripe = config('collections.stripe');
        $razor = config('collections.razorpay');
        if (filled($stripe['webhook']) && Str::startsWith((string) $stripe['secret'], app()->isProduction() ? ['sk_live_', 'rk_live_'] : ['sk_test_', 'rk_test_'])) {
            $providers['stripe'] = 'Stripe';
        }
        if ($invoice->currency === 'INR' && filled($razor['webhook']) && filled($razor['secret']) && filled($razor['account']) && Str::startsWith((string) $razor['key'], app()->isProduction() ? 'rzp_live_' : 'rzp_test_')) {
            $providers['razorpay'] = 'Razorpay';
        }

        return $providers;
    }

    public static function active(int $invoice): ?object
    {
        return DB::table('invoice_checkouts')->where('invoice_id', $invoice)->whereIn('status', ['opening', 'pending', 'unknown'])->where('expires_at', '>', now())->first();
    }

    /** Called while the invoice row is locked. */
    public function reserve(object $invoice, string $provider, string $amount): object
    {
        if (RecurringPayments::inFlight($invoice->id)) {
            throw ValidationException::withMessages(['amount' => 'Automatic payment is being reconciled. Check the balance before paying.']);
        }
        $minor = Ledger::minor($amount, $invoice->currency);
        if ($minor > $invoice->balance) {
            throw ValidationException::withMessages(['amount' => 'Choose an amount within the remaining balance.']);
        }
        if (! isset(self::providers($invoice)[$provider])) {
            throw ValidationException::withMessages(['provider' => 'This payment method is unavailable.']);
        }
        $active = self::active($invoice->id);
        if ($active) {
            if ($active->provider === $provider && $active->amount === $minor && $active->checkout_url) {
                return $active;
            }
            throw ValidationException::withMessages(['amount' => 'A checkout is already in progress. Refresh this invoice before trying again.']);
        }
        $data = ['invoice_id' => $invoice->id, 'reference' => (string) Str::uuid(), 'provider' => $provider, 'amount' => $minor,
            'currency' => $invoice->currency, 'status' => 'opening', 'expires_at' => now()->addMinutes(40), 'created_at' => now(), 'updated_at' => now()];
        if ($provider === 'simulation') {
            $data['status'] = 'simulated';
            $timezone = DB::table('workspaces')->where('id', $invoice->workspace_id)->value('timezone');
            Ledger::postReceipt($invoice, ['amount' => $minor, 'reference' => 'Demo-'.$data['reference'], 'paid_on' => now($timezone)->toDateString()], $invoice->paid);
        }
        DB::table('invoice_checkouts')->insert($data);

        return (object) $data;
    }

    public function redirectUrl(object $order): string
    {
        if (isset($order->checkout_url)) {
            return $order->checkout_url;
        }
        $stripe = $order->provider === 'stripe';
        $http = Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
        $return = rtrim(config('app.url'), '/').route('portal.return', [], false);
        try {
            $response = $stripe
                ? $http->asForm()->withToken(config('collections.stripe.secret'))->withHeaders(['Idempotency-Key' => $order->reference])
                    ->post('https://api.stripe.com/v1/checkout/sessions', [
                        'mode' => 'payment', 'payment_method_types' => ['card'], 'client_reference_id' => $order->reference,
                        'success_url' => $return, 'cancel_url' => $return, 'expires_at' => $order->expires_at->timestamp,
                        'adaptive_pricing' => ['enabled' => 'false'],
                        'line_items' => [['quantity' => 1, 'price_data' => ['product_data' => ['name' => 'Invoice payment'],
                            'unit_amount' => $order->amount, 'currency' => strtolower($order->currency)]]],
                    ])
                : $http->withBasicAuth(config('collections.razorpay.key'), config('collections.razorpay.secret'))
                    ->post('https://api.razorpay.com/v1/payment_links', [
                        'amount' => $order->amount, 'currency' => 'INR', 'accept_partial' => false, 'reference_id' => $order->reference,
                        'expire_by' => $order->expires_at->timestamp, 'description' => 'Invoice payment',
                        'callback_url' => $return, 'callback_method' => 'get', 'notify' => ['sms' => false, 'email' => false], 'reminder_enable' => false,
                    ]);
        } catch (ConnectionException) {
            $response = null;
        }
        $id = $response?->json('id');
        $url = $response?->json($stripe ? 'url' : 'short_url');
        $query = DB::table('invoice_checkouts')->where('reference', $order->reference)->where('status', 'opening');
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
}
