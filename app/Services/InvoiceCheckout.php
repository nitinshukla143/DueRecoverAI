<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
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

        return HostedPayment::open($order, false);
    }
}
