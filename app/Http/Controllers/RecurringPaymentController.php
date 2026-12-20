<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\Ledger;
use App\Services\PaymentReview;
use App\Services\RecurringPayments;
use App\Services\ResellerPayout;
use App\Services\WebhookSignature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecurringPaymentController extends Controller
{
    private function home(Ledger $ledger): int
    {
        $id = $ledger->workspace->id;
        abort_unless(Agency::primary($ledger->workspace->owner_id) === $id, 403);

        return $id;
    }

    public function index(Ledger $ledger): View
    {
        $home = $this->home($ledger);
        $workspace = $ledger->workspace;
        $mandates = DB::table('payment_mandates as m')->join('agency_contracts as a', 'm.contract_id', '=', 'a.id')->join('workspace_customers as c', 'c.id', '=', 'm.customer_id')->where('a.home_id', $home)->where('c.workspace_id', $home)
            ->select('m.id', 'm.state', 'm.currency', 'm.amount', 'm.provider', 'm.accepted_at', 'm.reason', 'c.name', 'a.next_on')->orderByDesc('m.id')->simplePaginate(10, ['*'], 'consents')->withQueryString();
        $charges = DB::table('recurring_charges as r')->join('workspace_invoices as i', 'i.id', '=', 'r.invoice_id')->where('i.workspace_id', $home)
            ->select('r.*', 'i.currency', 'i.total', 'i.number')->orderByDesc('r.id')->simplePaginate(15)->withQueryString();

        return view('recurring', compact('workspace', 'mandates', 'charges'));
    }

    public function revoke(Request $request, Ledger $ledger, int $mandate): RedirectResponse
    {
        $home = $this->home($ledger);
        $request->validate(['confirm' => 'accepted']);
        DB::transaction(function () use ($mandate, $home): void {
            $row = DB::table('payment_mandates')->whereIn('contract_id', DB::table('agency_contracts')->where('home_id', $home)->select('id'))->whereIn('state', ['active', 'pending'])->lockForUpdate()->find($mandate);
            abort_unless($row, 404);
            RecurringPayments::stop($row->contract_id, 'Owner revoked');
        });

        return back()->with('status', 'Mandate revoked. Already submitted payments may still settle.');
    }

    public function refresh(Ledger $ledger, int $charge, RecurringPayments $payments): RedirectResponse
    {
        $this->home($ledger);
        $row = DB::table('recurring_charges')->whereIn('invoice_id', $ledger->invoices()->select('id'))->find($charge);
        abort_unless($row, 404);
        $payments->refresh($row);

        return back()->with('status', 'Provider status checked.');
    }

    public function webhook(Request $request, string $provider, RecurringPayments $payments, ResellerPayout $payouts): Response
    {
        $stripe = $provider === 'stripe';
        WebhookSignature::verify($request, $stripe ? 'stripe' : 'razorpay', config($stripe ? 'collections.recurring_webhook' : 'billing.payouts.webhook'));
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event), 400);
        $id = $stripe ? ($event['id'] ?? null) : hash('sha256', $request->getContent());
        $type = $event[$stripe ? 'type' : 'event'] ?? null;
        abort_unless(is_string($id) && strlen($id) <= 140 && filled($id) && is_string($type) && strlen($type) <= 100, 400);
        $key = ['provider' => $provider, 'event_id' => $id];
        if (DB::table('recurring_events')->where($key)->exists()) {
            return response()->noContent();
        }
        if ($stripe) {
            abort_unless(($event['livemode'] ?? null) === app()->isProduction(), 400);
            $object = $event['data']['object'] ?? null;
            abort_unless(is_array($object), 400);
            if (str_starts_with($type, 'refund.') || str_starts_with($type, 'charge.dispute.') || in_array($type, ['charge.refunded', 'radar.early_fraud_warning.created'], true)) {
                app(PaymentReview::class)->event($type, $object);
            } elseif ($type === 'setup_intent.succeeded') {
                $payments->activate($object);
            } elseif (in_array($type, ['payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.processing', 'payment_intent.canceled', 'payment_intent.requires_action'], true)) {
                $intent = $object['id'] ?? null;
                abort_unless(is_string($intent) && str_starts_with($intent, 'pi_'), 400);
                $row = DB::table('recurring_charges')->where('intent', $intent)->first();
                if ($row && $row->state !== 'paid') {
                    $payments->refresh($row);
                }
            } elseif ($type === 'payment_method.detached') {
                $method = $object['id'] ?? null;
                abort_unless(is_string($method) && str_starts_with($method, 'pm_'), 400);
                DB::transaction(function () use ($method): void {
                    $mandate = DB::table('payment_mandates')->where('payment_method', $method)->where('state', 'active')->lockForUpdate()->first();
                    if ($mandate) {
                        RecurringPayments::stop($mandate->contract_id, 'Card detached');
                    }
                });
            } else {
                return response()->noContent();
            }
        } else {
            if (! str_starts_with($type, 'payout.')) {
                return response()->noContent();
            }
            $entity = $event['payload']['payout']['entity'] ?? null;
            abort_unless(is_array($entity) && is_string($entity['id'] ?? null) && is_string($entity['reference_id'] ?? null), 400);
            $row = DB::table('agency_payouts')->where('method', 'razorpayx')->where('home_id', config('billing.payouts.home'))->where('reference', $entity['reference_id'])->whereIn('state', ['processing', 'unknown', 'paid'])->first();
            if ($row) {
                abort_unless(! $row->provider_id || $row->provider_id === $entity['id'], 400);
                try {
                    $payouts->act($row->home_id, $row->id, 'check', $entity['id']);
                } catch (ValidationException) {
                    abort(502, 'Provider verification failed.');
                }
            }
        }
        DB::table('recurring_events')->insertOrIgnore($key + ['type' => $type, 'created_at' => now()]);

        return response()->noContent();
    }
}
