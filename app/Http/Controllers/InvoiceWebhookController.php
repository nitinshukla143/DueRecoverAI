<?php

namespace App\Http\Controllers;

use App\Services\InvoiceCheckout;
use App\Services\Ledger;
use App\Services\PaymentReview;
use App\Services\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider): Response
    {
        WebhookSignature::verify($request, $provider, config("collections.$provider.webhook"));
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event), 400);
        $data = $provider === 'stripe' ? $this->stripe($event) : $this->razorpay($event);
        if (! $data) {
            return response()->noContent();
        }
        $created = $event[$provider === 'stripe' ? 'created' : 'created_at'] ?? null;
        if (! Str::isUuid($data['reference'])) {
            return response()->noContent();
        }
        abort_unless(is_int($created) && $created > 0 && $created <= now()->timestamp + 300, 400);
        $order = DB::table('invoice_checkouts')->where('provider', $provider)->where('reference', $data['reference'])->first();
        if (! $order) {
            return response()->noContent();
        }
        DB::transaction(function () use ($order, $data, $created) {
            $invoice = DB::table('workspace_invoices')->lockForUpdate()->find($order->invoice_id);
            $query = DB::table('invoice_checkouts')->where('id', $order->id);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless(isset(InvoiceCheckout::providers($invoice)[$row->provider])
                && $row->reference === $data['reference'] && $row->currency === $data['currency']
                && $invoice->currency === $row->currency && $row->amount === $data['amount']
                && (! $row->provider_id || $row->provider_id === $data['id']), 400);
            if ($row->payment_id) {
                abort_unless($row->payment_id === $data['payment'], 400);

                return;
            }
            abort_if($row->status === 'rejected', 400);
            abort_if(DB::table('invoice_checkouts')->where('provider', $order->provider)->where('payment_id', $data['payment'])->exists(), 400);
            $zone = DB::table('workspaces')->where('id', $invoice->workspace_id)->value('timezone');
            $date = Carbon::createFromTimestampUTC($created)->setTimezone($zone)->toDateString();
            $paid = (int) DB::table('workspace_payments')->where('invoice_id', $invoice->id)->sum('amount');
            $review = $row->amount > $invoice->total - $invoice->settlement_credit - $paid || $date < $invoice->issued_on || $date > now($zone)->toDateString();
            $query->update(['status' => $review ? 'review' : 'paid', 'payment_id' => $data['payment'], 'provider_id' => $data['id'], 'checkout_url' => null, 'updated_at' => now()]);
            if (! $review) {
                Ledger::postReceipt($invoice, ['amount' => $row->amount, 'reference' => 'Online-'.$row->reference, 'paid_on' => $date], $paid);
                if ($row->provider === 'stripe') {
                    app(PaymentReview::class)->screenCheckout($invoice->workspace_id, $invoice->id, $row->reference);
                }
            }
        }, 3);

        return response()->noContent();
    }

    private function stripe(array $event): ?array
    {
        if (! in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return null;
        }
        $session = $event['data']['object'] ?? [];
        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }
        $key = config('collections.stripe.secret');
        abort_unless(filled($key) && ($event['livemode'] ?? null) === Str::startsWith($key, ['sk_live_', 'rk_live_'])
            && Str::startsWith($session['id'] ?? '', 'cs_') && Str::startsWith($session['payment_intent'] ?? '', 'pi_'), 400);

        return ['reference' => $session['client_reference_id'] ?? null, 'id' => $session['id'], 'payment' => $session['payment_intent'],
            'amount' => $session['amount_total'] ?? null, 'currency' => strtoupper($session['currency'] ?? '')];
    }

    private function razorpay(array $event): ?array
    {
        if (($event['event'] ?? null) !== 'payment_link.paid') {
            return null;
        }
        $link = $event['payload']['payment_link']['entity'] ?? [];
        $payment = $event['payload']['payment']['entity'] ?? [];
        abort_unless(filled(config('collections.razorpay.account')) && ($event['account_id'] ?? null) === config('collections.razorpay.account')
            && ($link['status'] ?? null) === 'paid' && ($payment['status'] ?? null) === 'captured' && ($payment['captured'] ?? false) === true
            && ($payment['amount_refunded'] ?? 0) === 0 && ($link['currency'] ?? null) === 'INR' && ($payment['currency'] ?? null) === 'INR'
            && ($link['amount_paid'] ?? null) === ($payment['amount'] ?? null) && ($link['amount'] ?? null) === ($payment['amount'] ?? null)
            && Str::startsWith($link['id'] ?? '', 'plink_') && Str::startsWith($payment['id'] ?? '', 'pay_'), 400);

        return ['reference' => $link['reference_id'] ?? null, 'id' => $link['id'], 'payment' => $payment['id'], 'amount' => $payment['amount'], 'currency' => 'INR'];
    }
}
