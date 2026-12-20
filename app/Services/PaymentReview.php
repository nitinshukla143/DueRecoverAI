<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentReview
{
    public function receipts(int $workspace): Builder
    {
        return DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')
            ->leftJoin('invoice_checkouts as c', function ($join): void {
                $join->on('c.invoice_id', '=', 'p.invoice_id')->on('c.reference', '=', DB::raw("substr(p.reference,case when p.reference like 'Demo-%' then 6 else 8 end)"));
            })->leftJoin('recurring_charges as r', function ($join): void {
                $join->on('r.invoice_id', '=', 'p.invoice_id')->on('r.reference', '=', DB::raw('substr(p.reference,8)'));
            })->where('i.workspace_id', $workspace)
            ->where(function (Builder $q): void {
                $q->where(function (Builder $q): void {
                    $q->where('p.reference', 'like', 'Online-%')->where(function (Builder $q): void {
                        $q->where(['c.provider' => 'stripe', 'c.status' => 'paid'])->whereColumn('c.amount', 'p.amount')->whereColumn('c.currency', 'i.currency')
                            ->orWhere(function (Builder $q): void {
                                $q->where('r.state', 'paid')->whereNotNull('r.intent')->whereColumn('p.amount', 'i.total');
                            });
                    });
                });
                if (app()->environment('demo')) {
                    $q->orWhere(['c.provider' => 'simulation', 'c.status' => 'simulated'])->where('p.reference', 'like', 'Demo-%');
                }
            })->select('p.*', 'i.workspace_id', 'i.currency', 'i.number', 'i.customer_id')->selectRaw('coalesce(c.payment_id,r.intent) as intent');
    }

    private function api(object $payment): PendingRequest
    {
        abort_unless(RecurringPayments::provider($payment) === 'stripe' && preg_match('/^pi_[A-Za-z0-9]+$/D', (string) $payment->intent), 403);

        return Http::baseUrl('https://api.stripe.com/v1/')->withoutRedirecting()->timeout(8)->asForm()->withToken(config('collections.stripe.secret'));
    }

    public function sync(object $payment, ?int $amount = null, ?int $owner = null, ?string $requestId = null): void
    {
        $lock = Cache::lock('payment-review-'.$payment->id, 60);
        abort_unless($lock->get(), 409);
        try {
            $demo = RecurringPayments::provider($payment) === 'simulation';
            if (! $demo) {
                foreach (['refund', 'dispute'] as $kind) {
                    $response = $this->api($payment)->get($kind.'s', ['payment_intent' => $payment->intent, 'limit' => 100]);
                    abort_unless($response->successful() && $response->json('has_more') === false && is_array($response->json('data')), 502);
                    foreach ($response->json('data') as $item) {
                        $this->record($payment, $kind, $item);
                    }
                }
            }
            if ($amount === null) {
                return;
            }
            $cases = DB::table('payment_cases')->where('payment_id', $payment->id);
            if ((clone $cases)->where('reference', $requestId)->exists()) {
                return;
            }
            if ((clone $cases)->where('open', true)->exists() || (clone $cases)->whereIn('state', ['lost', 'succeeded'])->sum('amount') + $amount > $payment->amount) {
                throw ValidationException::withMessages(['amount' => 'Resolve open cases and check the remaining refundable balance.']);
            }
            DB::table('payment_cases')->insert(['payment_id' => $payment->id, 'kind' => 'refund', 'state' => $demo ? 'succeeded' : 'unknown', 'open' => ! $demo, 'amount' => $amount, 'owner_id' => $owner, 'reference' => $requestId, 'created_at' => now(), 'updated_at' => now()]);
            if (! $demo) {
                $response = $this->api($payment)->withHeaders(['Idempotency-Key' => 'refund-'.$requestId])->post('refunds', ['payment_intent' => $payment->intent, 'amount' => $amount, 'metadata' => ['due_request' => $requestId]]);
                abort_unless($response->successful() && $response->json('metadata.due_request') === $requestId, 502, 'Refund outcome unknown. Reconcile before further action.');
                $this->record($payment, 'refund', $response->json());
            }
        } catch (ConnectionException) {
            abort(502, 'Provider unreachable. Reconcile before taking further action.');
        } finally {
            $lock->release();
        }
    }

    private function record(object $payment, string $kind, array $item): void
    {
        $refund = $kind === 'refund';
        abort_unless(preg_match($refund ? '/^re_[a-zA-Z0-9]+$/D' : '/^dp_[a-zA-Z0-9]+$/D', $item['id'] ?? '')
        && ($item['payment_intent'] ?? null) === $payment->intent && ($item['currency'] ?? null) === strtolower($payment->currency)
        && is_int($item['amount'] ?? null) && $item['amount'] > 0 && $item['amount'] <= $payment->amount && is_string($item['status'] ?? null), 502);
        $existing = DB::table('payment_cases')->where('external_id', $item['id'])->first();
        $reference = $item['metadata']['due_request'] ?? null;
        if (! $existing && $refund && Str::isUuid($reference)) {
            $existing = DB::table('payment_cases')->where('reference', $reference)->first();
        }
        abort_if($existing && ($existing->payment_id !== $payment->id || $existing->kind !== $kind || $existing->amount !== $item['amount'] || ($existing->external_id && $existing->external_id !== $item['id'])), 502);
        $state = $item['status'];
        $open = ! in_array($state, $refund ? ['succeeded', 'failed', 'canceled'] : ['won', 'lost', 'warning_closed', 'prevented'], true);
        $due = $item['evidence_details']['due_by'] ?? null;
        $values = ['external_id' => $item['id'], 'state' => $state, 'amount' => $item['amount'], 'open' => $open, 'reason' => $item['reason'] ?? null, 'deadline' => $open && $due ? gmdate('Y-m-d H:i:s', $due) : null, 'updated_at' => now()];
        if ($existing) {
            DB::table('payment_cases')->where('id', $existing->id)->update($values);
        } else {
            DB::table('payment_cases')->insert($values + ['payment_id' => $payment->id, 'reference' => (string) Str::uuid(), 'kind' => $kind, 'created_at' => now()]);
        }
        if (! $refund && ($open || ($state === 'lost' && $existing?->state !== 'lost'))) {
            $this->stop($payment);
        }
    }

    public function screenCheckout(int $workspace, int $invoice, string $reference): void
    {
        $recent = $this->receipts($workspace)->where('p.invoice_id', $invoice)->where('p.created_at', '>=', now()->subMinutes(10))->where('c.provider', 'stripe');
        if ((clone $recent)->count() < 4) {
            return;
        }
        $payment = $recent->where('p.reference', 'Online-'.$reference)->first();
        if ($payment) {
            $this->flag($payment, 'velocity_'.$payment->id, 'Four or more Stripe receipts on this invoice within ten minutes');
        }
    }

    private function flag(object $payment, string $signal, string $reason): void
    {
        DB::transaction(function () use ($payment, $signal, $reason): void {
            $created = DB::table('payment_cases')->insertOrIgnore(['payment_id' => $payment->id, 'reference' => (string) Str::uuid(), 'kind' => 'risk', 'external_id' => $signal, 'state' => 'flagged', 'open' => true, 'reason' => $reason, 'amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            if ($created) {
                $this->stop($payment);
            }
        });
    }

    private function stop(object $payment): void
    {
        DB::transaction(function () use ($payment): void {
            foreach (DB::table('agency_contracts')->where('home_id', $payment->workspace_id)->where('customer_id', $payment->customer_id)->lockForUpdate()->pluck('id') as $id) {
                RecurringPayments::stop($id, 'Payment risk review');
            }
        });
    }

    public function event(string $type, array $item): void
    {
        $intent = $item['payment_intent'] ?? null;
        if (! is_string($intent)) {
            return;
        }
        $payment = $this->receipts((int) config('collections.workspace_id'))->where(function (Builder $q) use ($intent): void {
            $q->where('c.payment_id', $intent)->orWhere('r.intent', $intent);
        })->first();
        if (! $payment || $payment->intent !== $intent) {
            return;
        }
        if ($type === 'radar.early_fraud_warning.created') {
            abort_unless(preg_match('/^issfr_[a-zA-Z0-9]+$/D', $item['id'] ?? ''), 400);
            $this->flag($payment, $item['id'], $item['fraud_type'] ?? 'Early fraud warning');
        } else {
            $this->sync($payment);
        }
    }
}
