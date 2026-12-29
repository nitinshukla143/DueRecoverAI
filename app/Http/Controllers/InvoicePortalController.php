<?php

namespace App\Http\Controllers;

use App\Services\CustomerInvoices;
use App\Services\Inbox;
use App\Services\Inventory;
use App\Services\InvoiceCheckout;
use App\Services\Ledger;
use App\Services\PaymentPlans;
use App\Services\RecurringPayments;
use App\Services\VoiceAgent;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoicePortalController extends Controller
{
    public function issue(Ledger $ledger, int $invoice): RedirectResponse
    {
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($invoice, $ledger, $token) {
            abort_unless($ledger->invoices()->lockForUpdate()->find($invoice), 404);
            DB::table('invoice_portals')->updateOrInsert(['invoice_id' => $invoice], ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(14)]);
        });
        $url = rtrim(config('app.url'), '/').route('portal.show', $token, false);

        return to_route('invoices.show', $invoice)->with('portal_link_'.$invoice, $url);
    }

    public function revoke(Ledger $ledger, int $invoice): RedirectResponse
    {
        abort_unless($ledger->invoices()->find($invoice), 404);
        DB::table('invoice_portals')->where('invoice_id', $invoice)->delete();

        return to_route('invoices.show', $invoice)->with('status', 'Portal link revoked. Existing provider checkouts may still complete.');
    }

    private function backToInvoice(string $token): RedirectResponse
    {
        return to_route(request()->routeIs('customer.invoice.*') ? 'customer.invoice.show' : 'portal.show', $token);
    }

    private function invoice(string $token, bool $lock = false): object
    {
        $portal = request()->routeIs('customer.invoice.*')
            ? CustomerInvoices::accessible(request()->user())->where('i.id', $token)->select('l.invoice_id')
            : DB::table('invoice_portals')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->select('invoice_id');
        $query = DB::table('workspace_invoices')->where('id', clone $portal);
        if ($lock) {
            $query->lockForUpdate();
        }
        $invoice = $query->first();
        abort_unless($invoice, 404);
        $id = $invoice->id;
        if ($lock) {
            abort_unless($portal->lockForUpdate()->first(), 404);
        }
        $invoice->customer = DB::table('workspace_customers')->where('workspace_id', $invoice->workspace_id)->where('id', $invoice->customer_id)->value('name');
        $invoice->paid = (int) DB::table('workspace_payments')->where('invoice_id', $id)->sum('amount');
        $invoice->balance = $invoice->total - $invoice->settlement_credit - $invoice->paid;

        return $invoice;
    }

    private function details(string $token, bool $paged = false): array
    {
        return DB::transaction(function () use ($token, $paged) {
            $invoice = $this->invoice($token);
            $workspace = DB::table('workspaces')->select('id', 'name', 'brand_name', 'brand_color', 'brand_email', 'locale', 'owner_id', 'timezone', 'term_limit', 'plan_limit')->find($invoice->workspace_id);
            $workspace->brand = DB::table('agency_brands')->where('workspace_id', $workspace->id)->first();
            app()->setLocale($workspace->locale);
            $payments = DB::table('workspace_payments')->where('invoice_id', $invoice->id)->orderByDesc('paid_on')->latest('id')->select(['id', 'paid_on', 'amount']);
            $payments = $paged ? $payments->paginate(10, ['*'], 'receipt_page') : $payments->get();

            $invoice->items = Inventory::invoiceLines($invoice->id);

            return compact('invoice', 'workspace', 'payments', 'token');
        });
    }

    public function show(string $token): View
    {
        $data = $this->details($token, true);
        $invoice = $data['invoice'];

        $plan = PaymentPlans::current($invoice->id);
        $privateDraft = $plan?->state === 'draft';
        if ($privateDraft) {
            $plan = null;
        }
        $today = now($data['workspace']->timezone)->toDateString();
        $timeline = $plan ? PaymentPlans::timeline($plan, $invoice->balance, $today) : collect();

        $discount = ! $privateDraft && ! $plan && $invoice->discount_until >= $today && ! $invoice->settlement_credit && $invoice->balance > $invoice->early_discount ? $invoice->early_discount : 0;
        $data['discount'] = $discount;
        $agreement = RecurringPayments::agreement($invoice);
        $data['agreement'] = $agreement;
        $data['mandate'] = $agreement ? RecurringPayments::current($agreement->id) : null;
        $data['autopay'] = RecurringPayments::provider($invoice);
        $data['collecting'] = RecurringPayments::inFlight($invoice->id);

        return view('portal', $data + compact('plan', 'timeline', 'today', 'privateDraft') + ['providers' => InvoiceCheckout::providers($invoice), 'active' => InvoiceCheckout::active($invoice->id)]);
    }

    public function pdf(string $token, ?int $receipt = null): Response
    {
        $data = $this->details($token);
        $filename = 'invoice-'.$data['invoice']->number;
        if ($receipt !== null) {
            $data['receipt'] = $data['payments']->firstWhere('id', $receipt);
            abort_unless($data['receipt'], 404);
            $filename = 'receipt-'.$receipt;
        }
        $pdf = new Dompdf;
        $pdf->loadHtml(view('pdf', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"']);
    }

    public function checkout(Request $request, string $token, InvoiceCheckout $checkout): RedirectResponse
    {
        $input = $request->validate(['provider' => 'required|string|in:stripe,razorpay,simulation', 'amount' => 'required|string|max:16']);
        $order = DB::transaction(fn (): object => $checkout->reserve($this->invoice($token, true), $input['provider'], $input['amount']));

        if ($order->provider === 'simulation') {
            return $this->backToInvoice($token)->with('status', 'Demo receipt recorded. No money moved.');
        }

        return redirect()->away($checkout->redirectUrl($order), 303);
    }

    public function mandate(Request $request, string $token, RecurringPayments $payments): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:enroll,stop', 'confirm' => 'accepted', 'amount' => 'required_if:action,enroll|integer', 'currency' => 'required_if:action,enroll|string', 'day' => 'required_if:action,enroll|integer', 'terms' => 'required_if:action,enroll|integer']);
        $mandate = DB::transaction(function () use ($data, $payments, $token): ?object {
            $invoice = $this->invoice($token, true);
            if ($data['action'] === 'stop') {
                $contract = RecurringPayments::agreement($invoice);
                abort_unless($contract, 404);
                RecurringPayments::stop($contract->id, 'Customer withdrew consent');

                return null;
            }

            return $payments->enroll($invoice, $data);
        }, 3);
        if ($mandate?->provider === 'stripe') {
            return redirect()->away($payments->setup($mandate));
        }

        return $this->backToInvoice($token)->with('status', $mandate ? 'Simulation enabled. No real funds will move.' : 'Automatic payments stopped. Submitted payments may still settle.');
    }

    public function unsubscribe(Request $request, string $token): RedirectResponse
    {
        $channel = $request->validate(['channel' => 'required|in:email,whatsapp,voice'])['channel'];
        DB::transaction(function () use ($channel, $token): void {
            $invoice = $this->invoice($token, true);
            $customer = DB::table('workspace_customers')->where('workspace_id', $invoice->workspace_id)->lockForUpdate()->find($invoice->customer_id);
            if ($channel === 'voice') {
                if ($customer->voice_opt_in) {
                    VoiceAgent::withdraw($customer, 'Invoice portal');
                }

                return;
            }
            $recipient = $channel === 'email' ? $customer->email : $customer->phone;
            if ($recipient && ! Inbox::blocked($invoice->workspace_id, $channel, $recipient)) {
                Inbox::suppress($invoice->workspace_id, $channel, $recipient, 'Invoice portal', $customer->id);
            }
        }, 3);

        return $this->backToInvoice($token)->with('status', __('Preference saved'));
    }

    public function plan(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:request,accept,decline', 'previous' => 'required|integer|min:0']);
        DB::transaction(function () use ($token, $request, $data): void {
            $invoice = $this->invoice($token, true);
            $workspace = DB::table('workspaces')->lockForUpdate()->find($invoice->workspace_id);
            abort_if($request->user()?->id === $workspace->owner_id, 403);
            if ($data['action'] === 'request') {
                PaymentPlans::propose($workspace, $invoice, $request->only(['parts', 'first_due', 'cadence', 'previous']) + ['discount' => 0], 'Customer');
            } else {
                PaymentPlans::decide($workspace, $invoice, (int) $data['previous'], $data['action']);
            }
        }, 3);

        return $this->backToInvoice($token)->with('status', 'Response saved. No payment was taken.');
    }

    public function reply(Request $request, string $token): RedirectResponse
    {
        DB::transaction(function () use ($request, $token) {
            $invoice = $this->invoice($token, true);
            abort_unless($invoice->balance > 0, 409);
            $timezone = DB::table('workspaces')->where('id', $invoice->workspace_id)->value('timezone');
            $today = now($timezone)->toDateString();
            $input = $request->validate(['kind' => 'required|in:promise,extension,dispute', 'body' => 'required|string|max:1500',
                'promised_on' => 'exclude_unless:kind,promise|required|date_format:Y-m-d|after_or_equal:'.$today,
                'amount' => 'exclude_unless:kind,promise|required|string|max:16']);
            $amount = isset($input['amount']) ? Ledger::minor($input['amount'], $invoice->currency) : null;
            if ($amount > $invoice->balance) {
                throw ValidationException::withMessages(['amount' => 'Promise exceeds the outstanding balance.']);
            }
            DB::table('workspace_recovery')->insert(['invoice_id' => $invoice->id, 'kind' => 'reply', 'state' => 'pending',
                'source' => 'Customer portal', 'body' => ucfirst($input['kind']).' — '.$input['body'], 'disputed' => $input['kind'] === 'dispute',
                'balance' => $invoice->balance, 'amount' => $amount, 'promised_on' => $input['promised_on'] ?? null,
                'received_on' => $today, 'created_at' => now(), 'updated_at' => now()]);
        });

        return $this->backToInvoice($token)->with('status', 'Your message is ready for the business to review. Your balance has not changed.');
    }
}
