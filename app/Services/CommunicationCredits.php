<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommunicationCredits
{
    public static function supported(int $workspace, string $channel): bool
    {
        if ($channel === 'voice') {
            return VoiceAgent::enabled($workspace) && ! DB::table('workspaces')->where('id', $workspace)->value('private_ai');
        }
        $mapped = config('services.inbox.workspace');

        return config('services.reminders.whatsapp') === true && (! filled($mapped) || (string) $workspace === (string) $mapped) &&
        filled(config('services.reminders.token')) && ctype_digit((string) config('services.reminders.phone_id')) &&
        filled(config('services.reminders.template')) && preg_match('/^v\d+\.\d+$/D', (string) config('services.reminders.version'));
    }

    public static function available(string $provider): bool
    {
        if (! config('billing.credits.enabled') || ! filled(config("billing.$provider.webhook")) || ! filled(config("billing.$provider.secret")) || app()->environment('demo')) {
            return false;
        }

        return $provider === 'stripe' ? Str::startsWith(config('billing.stripe.secret'), app()->isProduction() ? ['sk_live_', 'rk_live_'] : ['sk_test_', 'rk_test_']) :
            filled(config('billing.razorpay.account')) && Str::startsWith((string) config('billing.razorpay.key'), app()->isProduction() ? 'rzp_live_' : 'rzp_test_');
    }

    public static function checkout(int $workspace, string $channel, string $provider): string
    {
        if (! self::available($provider) || ! self::supported($workspace, $channel)) {
            throw ValidationException::withMessages(['provider' => 'Credit checkout unavailable.']);
        }
        $order = DB::transaction(function () use ($workspace, $channel, $provider): object {
            Subscriptions::lock($workspace);
            $active = DB::table('credit_orders')->where('workspace_id', $workspace)->where('channel', $channel)->whereIn('status', ['pending', 'opening', 'unknown'])->where('expires_at', '>', now())->first();
            if ($active) {
                if ($active->provider === $provider && $active->checkout_url) {
                    return $active;
                }
                throw ValidationException::withMessages(['provider' => 'A checkout for this channel is already in progress. Check payment history before retrying.']);
            }
            $pack = config("billing.credits.packs.$channel");
            $currency = $provider === 'stripe' ? 'USD' : 'INR';
            $values = ['workspace_id' => $workspace, 'reference' => (string) Str::uuid(), 'provider' => $provider, 'channel' => $channel, 'units' => $pack['units'], 'amount' => $pack[$currency], 'currency' => $currency, 'status' => 'opening', 'expires_at' => now()->addMinutes(40), 'created_at' => now(), 'updated_at' => now()];
            DB::table('credit_orders')->insert($values);

            return (object) $values;
        });

        return $order->checkout_url ?? HostedPayment::open($order, true);
    }

    public static function receive(array $event, string $provider): void
    {
        $reference = $provider === 'stripe' ? data_get($event, 'data.object.client_reference_id') : data_get($event, 'payload.payment_link.entity.reference_id');
        if (! is_string($reference) || ! Str::isUuid($reference) || ! DB::table('credit_orders')->where('reference', $reference)->where('provider', $provider)->exists()) {
            return;
        }
        $payment = HostedPayment::parse($event, $provider, true);
        if (! $payment) {
            return;
        }
        DB::transaction(function () use ($payment, $reference, $provider): void {
            $order = DB::table('credit_orders')->where('reference', $reference)->lockForUpdate()->first();
            abort_unless($order->provider === $provider && $order->provider_id === $payment['id'] && $order->currency === $payment['currency'] && $order->amount === $payment['amount'], 400);
            if ($order->status === 'paid') {
                abort_unless($order->payment_id === $payment['payment'], 409);

                return;
            }
            abort_unless($order->status === 'pending', 409);
            DB::table('credit_orders')->where('id', $order->id)->update(['status' => 'paid', 'payment_id' => $payment['payment'], 'checkout_url' => null, 'updated_at' => now()]);
            $key = ['workspace_id' => $order->workspace_id, 'channel' => $order->channel];
            DB::table('credit_wallets')->insertOrIgnore($key);
            DB::table('credit_wallets')->where($key)->increment('balance', $order->units);
        }, 3);
    }

    public static function reserve(int $workspace, string $channel, int $source): bool
    {
        if (! config('billing.credits.enabled')) {
            return true;
        }
        $key = ['workspace_id' => $workspace, 'channel' => $channel];
        if (! DB::table('credit_wallets')->where($key)->where('balance', '>', 0)->decrement('balance')) {
            return false;
        }
        DB::table('credit_usage')->insert($key + ['source_id' => $source, 'status' => 'held', 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    public static function settle(string $channel, int $source, bool $accepted, ?int $reviewer = null): void
    {
        DB::transaction(function () use ($channel, $source, $accepted, $reviewer): void {
            $usage = DB::table('credit_usage')->where('channel', $channel)->where('source_id', $source)->where('status', 'held')->lockForUpdate()->first();
            if (! $usage) {
                return;
            }
            if (! $accepted) {
                DB::table('credit_wallets')->where('workspace_id', $usage->workspace_id)->where('channel', $channel)->increment('balance');
            }
            DB::table('credit_usage')->where('id', $usage->id)->update(['status' => $accepted ? 'used' : 'released', 'reviewed_by' => $reviewer, 'updated_at' => now()]);
        }, 3);
    }
}
