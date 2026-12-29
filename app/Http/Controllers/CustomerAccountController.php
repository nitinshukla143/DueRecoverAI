<?php

namespace App\Http\Controllers;

use App\Services\CustomerInvoices;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerAccountController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return view('customer-account');
        }
        $balances = CustomerInvoices::balances($user);
        $totals = DB::query()->fromSub(clone $balances, 'balances')->groupBy('currency')
            ->selectRaw('currency,sum(case when balance>0 then balance else 0 end) as outstanding,sum(paid) as received,count(*) as invoices')->get();
        $invoices = $balances->orderByRaw('case when total > settlement_credit + paid then 0 else 1 end')->orderBy('due_on')->orderBy('id')->paginate(15)->withQueryString();
        $payments = CustomerInvoices::accessible($user)->join('workspace_payments as r', 'r.invoice_id', '=', 'i.id')
            ->select('r.id', 'r.invoice_id', 'r.amount', 'r.paid_on', 'i.number', 'i.currency', 'w.name as business')
            ->latest('r.paid_on')->latest('r.id')->paginate(15, ['*'], 'receipts')->withQueryString();

        return view('customer-account', compact('totals', 'invoices', 'payments'));
    }

    public function link(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasVerifiedEmail(), 403);
        $input = $request->validate(['invoice_link' => 'required|string|max:2048'])['invoice_link'];
        if (! preg_match('~/pay/([a-f0-9]{64})/?$~D', $input, $match)) {
            throw ValidationException::withMessages(['invoice_link' => 'Paste the complete private invoice link.']);
        }
        $hash = hash('sha256', $match[1]);
        DB::transaction(function () use ($hash, $user): void {
            $invoice = DB::table('invoice_portals as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')
                ->join('workspace_customers as c', 'c.id', '=', 'i.customer_id')->whereColumn('c.workspace_id', 'i.workspace_id')
                ->where('p.token_hash', $hash)->where('p.expires_at', '>', now())->lockForUpdate()->first(['i.id', 'i.customer_id', 'c.email']);
            if (! $invoice || ! hash_equals($user->email, (string) $invoice->email)) {
                throw ValidationException::withMessages(['invoice_link' => 'Check the invoice link and verified billing email, or ask the business for a new link.']);
            }
            DB::table('customer_invoice_links')->updateOrInsert(['user_id' => $user->id, 'invoice_id' => $invoice->id], ['customer_id' => $invoice->customer_id, 'token_hash' => $hash, 'created_at' => now()]);
        }, 3);

        return to_route('customer.index')->with('status', 'Invoice added.');
    }

    public function forget(Request $request, int $invoice): RedirectResponse
    {
        DB::table('customer_invoice_links')->where('user_id', $request->user()->id)->where('invoice_id', $invoice)->delete();

        return to_route('customer.index')->with('status', 'Removed from your account. The original link remains valid until expiry or revocation.');
    }

    public function statement(Request $request): Response
    {
        $rows = CustomerInvoices::balances($request->user())->orderBy('currency')->orderBy('business')->orderBy('issued_on')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);
        $pdf = new Dompdf;
        $pdf->loadHtml(view('customer-statement', compact('rows'))->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="invoice-statement.pdf"']);
    }
}
