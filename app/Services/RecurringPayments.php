<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecurringPayments
{
    public static function provider(object $invoice): ?string
    {
        $available = InvoiceCheckout::providers($invoice);
        if (isset($available['simulation'])) {
            return 'simulation';
        }

        return isset($available['stripe']) && filled(config('collections.recurring_webhook')) ? 'stripe' : null;
    }

    public static function agreement(object $invoice): ?object
    {
        return DB::table('agency_contracts as a')->join('agency_cycles as y', 'y.contract_id', '=', 'a.id')
            ->where('y.invoice_id', $invoice->id)->where('a.customer_id', $invoice->customer_id)->where('a.home_id', $invoice->workspace_id)
            ->where('a.enabled', true)->select('a.*')->first();
    }

    public static function current(int $contract): ?object
    {
        return DB::table('payment_mandates')->where('contract_id', $contract)->whereIn('state', ['active', 'pending'])->latest('id')->first();
    }

    public static function stop(int $contract, string $reason): void
    {
        $mandates = DB::table('payment_mandates')->where('contract_id', $contract)->whereIn('state', ['active', 'pending']);
        $ids = (clone $mandates)->lockForUpdate()->pluck('id');
        $mandates->update(['state' => 'revoked', 'revoked_at' => now(), 'reason' => $reason, 'updated_at' => now()]);
        DB::table('recurring_charges')->whereIn('mandate_id', $ids)->whereIn('state', ['scheduled', 'retry'])->update(['state' => 'cancelled', 'reason' => $reason, 'next_at' => null, 'updated_at' => now()]);
    }

    private function stripe(): PendingRequest
    {
        return Http::asForm()->withToken(config('collections.stripe.secret'))->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(12)->baseUrl('https://api.stripe.com/v1');
    }

    public function enroll(object $invoice, array $input): object
    {
        $agreement = self::agreement($invoice);
        $provider = self::provider($invoice);
        abort_unless($agreement && $provider, 403);
        $contract = DB::table('agency_contracts')->where('enabled', true)->lockForUpdate()->find($agreement->id);
        abort_unless($contract && $contract->customer_id === $invoice->customer_id && $contract->fee == (int) $input['amount'] && $contract->currency === $input['currency'] && $contract->terms == (int) $input['terms'] && $contract->billing_day == (int) $input['day'], 409);
        abort_if(self::current($contract->id), 409);
        abort_if(DB::table('payment_cases as f')->join('workspace_payments as p', 'p.id', '=', 'f.payment_id')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->where('i.customer_id', $invoice->customer_id)->whereIn('f.kind', ['risk', 'dispute'])->where('f.open', true)->exists(), 409);
        $id = DB::table('payment_mandates')->insertGetId(['contract_id' => $contract->id, 'customer_id' => $invoice->customer_id,
            'provider' => $provider, 'state' => $provider === 'simulation' ? 'active' : 'pending', 'reference' => (string) Str::uuid(),
            'amount' => $contract->fee, 'currency' => $contract->currency, 'billing_day' => $contract->billing_day, 'terms' => $contract->terms,
            'accepted_at' => $provider === 'simulation' ? now() : null, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('payment_mandates')->find($id);
    }

    public function setup(object $mandate): string
    {
        $scope = DB::table('payment_mandates')->where('id', $mandate->id)->where('state', 'pending');
        $return = rtrim(config('app.url'), '/').route('portal.return', [], false);
        try {
            $customer = $this->stripe()->withHeaders(['Idempotency-Key' => 'customer-'.$mandate->reference])->post('customers', ['metadata' => ['agreement' => $mandate->reference]]);
            $id = $customer->json('id');
            if ($customer->successful() && is_string($id) && preg_match('/^cus_[a-zA-Z0-9]+$/D', $id) && (clone $scope)->update(['stripe_customer' => $id])) {
                $session = $this->stripe()->withHeaders(['Idempotency-Key' => 'setup-'.$mandate->reference])->post('checkout/sessions', [
                    'customer' => $id, 'mode' => 'setup', 'payment_method_types' => ['card'], 'currency' => strtolower($mandate->currency),
                    'setup_intent_data' => ['metadata' => ['agreement' => $mandate->reference]], 'success_url' => $return, 'cancel_url' => $return,
                ]);
                $url = $session->json('url');
                if ($session->successful() && $session->json('customer') === $id && is_string($url) && str_starts_with($url, 'https://checkout.stripe.com/')) {
                    return $url;
                }
            }
        } catch (ConnectionException) {
            /** Incomplete setup cannot authorize a debit. */
        }
        $scope->update(['state' => 'failed', 'updated_at' => now()]);
        throw ValidationException::withMessages(['mandate' => 'Card setup could not be opened. No payment was requested.']);
    }

    public function activate(array $setup): void
    {
        $ref = $setup['metadata']['agreement'] ?? '';
        if (! is_string($ref) || ! Str::isUuid($ref)) {
            return;
        }
        DB::transaction(function () use ($setup, $ref): void {
            $mandate = DB::table('payment_mandates')->where('reference', $ref)->where('provider', 'stripe')->lockForUpdate()->first();
            if (! $mandate || $mandate->state !== 'pending') {
                return;
            }
            $contract = DB::table('agency_contracts')->find($mandate->contract_id);
            abort_unless((string) $contract->home_id === (string) config('collections.workspace_id') && $mandate->stripe_customer && $mandate->stripe_customer === ($setup['customer'] ?? null) && ($setup['status'] ?? null) === 'succeeded' && ($setup['usage'] ?? null) === 'off_session' && preg_match('/^pm_[a-zA-Z0-9]+$/D', $setup['payment_method'] ?? '') && preg_match('/^seti_[a-zA-Z0-9]+$/D', $setup['id'] ?? ''), 400);
            if (! $contract->enabled || $mandate->created_at < now()->subDay()->toDateTimeString()) {
                return;
            }
            DB::table('payment_mandates')->where('id', $mandate->id)->update(['payment_method' => $setup['payment_method'], 'setup_id' => $setup['id'], 'state' => 'active', 'accepted_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    public static function schedule(object $contract, int $invoice, string $period, string $today, string $timezone): void
    {
        $mandate = self::current($contract->id);
        if (! $mandate || $mandate->state !== 'active' || $mandate->customer_id !== $contract->customer_id || $mandate->amount != $contract->fee || $mandate->currency !== $contract->currency || $mandate->billing_day != $contract->billing_day || $mandate->terms != $contract->terms || $period !== substr($today, 0, 7)) {
            return;
        }
        DB::table('recurring_charges')->insert(['mandate_id' => $mandate->id, 'invoice_id' => $invoice, 'reference' => (string) Str::uuid(), 'state' => 'scheduled',
            'next_at' => now($timezone)->startOfDay()->addDays($contract->terms)->utc(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function inFlight(int $invoice): bool
    {
        return DB::table('recurring_charges')->where('invoice_id', $invoice)->whereIn('state', ['processing', 'unknown', 'review'])->exists();
    }

    private function change(int $id, string $state, ?string $reason = null, array $extra = []): void
    {
        DB::table('recurring_charges')->where('id', $id)->update($extra + ['state' => $state, 'reason' => $reason, 'next_at' => null, 'updated_at' => now()]);
    }

    private function eligible(object $invoice, object $mandate): bool
    {
        $contract = self::agreement($invoice);

        return $mandate->state === 'active' && $contract && $contract->id === $mandate->contract_id && $invoice->currency === $mandate->currency && $invoice->total == $mandate->amount
            && self::provider($invoice) === $mandate->provider && ! $invoice->settlement_credit && ! $invoice->active_plan_id
            && ! DB::table('workspace_payments')->where('invoice_id', $invoice->id)->exists()
            && ! DB::table('invoice_checkouts')->where('invoice_id', $invoice->id)->whereNotIn('status', ['rejected', 'expired'])->exists()
            && ! DB::table('workspace_recovery')->where('invoice_id', $invoice->id)->whereNull('resolved_at')->whereIn('state', ['pending', 'confirmed'])
                ->where(fn ($q) => $q->where('disputed', true)->orWhereNotNull('promised_on'))->exists();
    }

    public function collect(int $id): void
    {
        $claim = DB::transaction(function () use ($id): ?array {
            $query = DB::table('recurring_charges')->where('id', $id);
            $record = (clone $query)->first();
            if (! $record) {
                return null;
            }
            $invoice = DB::table('workspace_invoices')->lockForUpdate()->find($record->invoice_id);
            $mandate = DB::table('payment_mandates')->lockForUpdate()->find($record->mandate_id);
            $charge = $query->whereIn('state', ['scheduled', 'retry'])->where('next_at', '<=', now())->lockForUpdate()->first();
            if (! $charge) {
                return null;
            }
            if (! $this->eligible($invoice, $mandate) || $charge->next_at < now()->subDay()->toDateTimeString()) {
                $this->change($id, 'cancelled', 'Review the balance, mandate, payment activity or missed collection window.');

                return null;
            }
            $this->change($id, 'processing', null, ['attempts' => $charge->attempts + 1]);

            return [$mandate, $charge];
        }, 3);
        if (! $claim) {
            return;
        }
        [$mandate,$charge] = $claim;
        if ($mandate->provider === 'simulation') {
            $this->settle($charge->id);

            return;
        }
        try {
            if (! $charge->intent) {
                $response = $this->stripe()->withHeaders(['Idempotency-Key' => 'intent-'.$charge->reference])->post('payment_intents', [
                    'amount' => $mandate->amount, 'currency' => strtolower($mandate->currency), 'customer' => $mandate->stripe_customer,
                    'payment_method_types' => ['card'], 'metadata' => ['charge' => $charge->reference],
                ]);
                $intent = $response->json();
                if (! $response->successful() || ! is_array($intent) || ! $this->matches($intent, $mandate, $charge) || ($intent['status'] ?? null) !== 'requires_payment_method') {
                    $this->change($id, 'failed', 'Unconfirmed intent creation failed. No debit requested.');

                    return;
                }
                $charge->intent = $intent['id'];
                DB::table('recurring_charges')->where('id', $id)->update(['intent' => $charge->intent]);
            }
            $mandate = DB::table('payment_mandates')->find($mandate->id);
            if (! DB::table('recurring_charges')->where('id', $id)->where('state', 'processing')->exists()) {
                return;
            }
            if (! $this->eligible(DB::table('workspace_invoices')->find($charge->invoice_id), $mandate)) {
                $this->change($id, 'cancelled', 'Eligibility changed before confirmation.');

                return;
            }
            $response = $this->stripe()->withHeaders(['Idempotency-Key' => $charge->reference.'-'.($charge->attempts + 1)])->post('payment_intents/'.$charge->intent.'/confirm', [
                'payment_method' => $mandate->payment_method, 'off_session' => 'true',
            ]);
            $result = $response->successful() ? $response->json() : $response->json('error.payment_intent');
            if (is_array($result) && $this->matches($result, $mandate, $charge)) {
                $this->apply($charge, $result);

                return;
            }
        } catch (ConnectionException) {
            /** A lost confirmation response must never trigger another debit. */
        }
        DB::table('recurring_charges')->where('id', $id)->where('state', 'processing')->update(['state' => $charge->intent ? 'unknown' : 'failed', 'reason' => 'Check provider outcome.', 'updated_at' => now()]);
    }

    private function matches(array $intent, object $mandate, object $charge): bool
    {
        return is_string($intent['id'] ?? null) && preg_match('/^pi_[a-zA-Z0-9]+$/D', $intent['id']) && (! $charge->intent || $charge->intent === $intent['id'])
            && ($intent['livemode'] ?? null) === app()->isProduction() && ($intent['customer'] ?? null) === $mandate->stripe_customer && ($intent['metadata']['charge'] ?? null) === $charge->reference
            && ($intent['amount'] ?? null) === (int) $mandate->amount && ($intent['currency'] ?? null) === strtolower($mandate->currency);
    }

    public function refresh(object $charge): void
    {
        $mandate = DB::table('payment_mandates')->find($charge->mandate_id);
        $invoice = DB::table('workspace_invoices')->find($charge->invoice_id);
        abort_unless($charge->intent && $mandate->provider === 'stripe' && self::provider($invoice) === 'stripe', 403);
        $response = $this->stripe()->get('payment_intents/'.$charge->intent);
        $intent = $response->json();
        abort_unless($response->successful() && is_array($intent) && $this->matches($intent, $mandate, $charge), 502);
        $this->apply($charge, $intent);
    }

    private function apply(object $charge, array $intent): void
    {
        DB::transaction(function () use ($charge, $intent): void {
            $invoice = DB::table('workspace_invoices')->lockForUpdate()->find($charge->invoice_id);
            $row = DB::table('recurring_charges')->lockForUpdate()->find($charge->id);
            if (in_array($row->state, ['paid', 'review'], true)) {
                return;
            }
            $mandate = DB::table('payment_mandates')->find($row->mandate_id);
            $state = $intent['status'] ?? '';
            if ($state === 'succeeded') {
                if (($intent['amount_received'] ?? null) !== (int) $mandate->amount || ($intent['payment_method'] ?? null) !== $mandate->payment_method) {
                    $this->change($row->id, 'review', 'Verify captured amount and payment method.');

                    return;
                }
                $this->settle($row->id);

                return;
            }
            if (! in_array($row->state, ['processing', 'unknown'], true)) {
                return;
            }
            if ($state === 'requires_payment_method') {
                $failure = $intent['latest_charge'] ?? null;
                if (! $failure && filled($intent['last_payment_error']['code'] ?? null)) {
                    $this->change($row->id, 'failed', 'No confirmed debit. Manual payment required.');

                    return;
                }
                if (! $failure || $failure === $row->failure_id) {
                    return;
                }
                $retry = $row->attempts < 3 && ($intent['last_payment_error']['decline_code'] ?? null) === 'insufficient_funds' && $this->eligible($invoice, $mandate);
                $this->change($row->id, $retry ? 'retry' : 'failed', $retry ? 'Insufficient funds' : 'Manual payment required', ['failure_id' => $failure, 'next_at' => $retry ? now()->addHours($row->attempts === 1 ? 24 : 72) : null]);
            } elseif (in_array($state, ['requires_action', 'canceled'], true)) {
                $this->change($row->id, 'failed', 'Authentication or manual payment required.');
            }
        }, 3);
    }

    private function settle(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $row = DB::table('recurring_charges')->lockForUpdate()->find($id);
            if ($row->state === 'paid') {
                return;
            }
            $invoice = DB::table('workspace_invoices')->lockForUpdate()->find($row->invoice_id);
            $paid = (int) DB::table('workspace_payments')->where('invoice_id', $invoice->id)->sum('amount');
            $mandate = DB::table('payment_mandates')->find($row->mandate_id);
            if ($paid || $invoice->settlement_credit || $invoice->total != $mandate->amount || $invoice->currency !== $mandate->currency || $invoice->customer_id !== $mandate->customer_id) {
                $this->change($id, 'review', 'Payment overlaps a receipt or credit.');

                return;
            }
            $zone = DB::table('workspaces')->where('id', $invoice->workspace_id)->value('timezone');
            Ledger::postReceipt($invoice, ['amount' => (int) $invoice->total, 'reference' => 'Online-'.$row->reference, 'paid_on' => now($zone)->toDateString()], 0);
            $this->change($id, 'paid');
        }, 3);
    }
}
