<?php

namespace App\Http\Controllers;

use App\Services\HostedPayment;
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
        $data = HostedPayment::parse($event, $provider, false);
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
}
