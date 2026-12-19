<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\PaymentPlans;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NegotiationController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $input = $request->validate(['invoice' => 'sometimes|integer', 'filter' => 'sometimes|in:all,missed,requested,active,offered,draft,completed']);
        $filter = $input['filter'] ?? 'all';
        $invoice = null;
        $plan = null;
        $timeline = collect();
        $query = DB::table('payment_plans as p')->joinSub($ledger->balances(), 'b', 'p.invoice_id', '=', 'b.id')->select('p.*', 'b.number', 'b.balance as outstanding', 'b.currency', 'b.customer')->orderByDesc('p.id');
        if (isset($input['invoice'])) {
            $invoice = $ledger->balances()->where('i.id', $input['invoice'])->first();
            abort_unless($invoice, 404);
            $plan = PaymentPlans::current($invoice->id);
            if ($plan) {
                $timeline = PaymentPlans::timeline($plan, $invoice->balance, $today);
            }
            $query->where('p.invoice_id', $invoice->id);
        }
        if ($filter === 'missed') {
            $query->whereIn('p.id', PaymentPlans::missed($ledger));
        } elseif ($filter !== 'all') {
            $query->where('p.state', $filter);
        }
        $plans = $query->paginate(15)->withQueryString();

        return view('negotiations', compact('workspace', 'today', 'plans', 'plan', 'invoice', 'timeline', 'filter'));
    }

    public function rules(Request $request, Ledger $ledger): RedirectResponse
    {
        $values = $request->validate(['plan_limit' => 'required|integer|between:1,12', 'term_limit' => 'required|integer|between:7,365', 'discount_limit' => 'required|integer|between:0,50']);
        DB::table('workspaces')->where('owner_id', $request->user()->id)->where('id', $ledger->workspace->id)->update($values + ['updated_at' => now()]);

        return to_route('negotiations')->with('status', 'Rules saved. Review outstanding offers against these limits.');
    }

    public function change(Request $request, Ledger $ledger, RecoveryAssistant $assistant, int $invoice): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:propose,suggest,approve,withdraw', 'previous' => 'required|integer|min:0']);
        $action = $data['action'];
        $input = $request->only(['previous', 'cadence', 'parts', 'first_due', 'discount']);
        $source = 'Owner';
        if ($action === 'suggest') {
            $bill = $ledger->balances()->where('i.id', $invoice)->first();
            abort_unless($bill, 404);
            $current = PaymentPlans::current($invoice);
            PaymentPlans::check(! $bill->active_plan_id && $bill->balance > 0 && ($current?->id ?? 0) == (int) $data['previous'], 'Check the latest invoice and proposal.');
            $limit = min($bill->balance, $ledger->workspace->plan_limit);
            $options = [];
            foreach (['weekly' => 7, 'fortnightly' => 14, 'monthly' => 31] as $cadence => $interval) {
                for ($parts = 1; $parts <= $limit && 7 + ($parts - 1) * $interval <= $ledger->workspace->term_limit; $parts++) {
                    $options[$cadence.'_'.$parts] = compact('cadence', 'parts');
                }
            }
            $choice = 'weekly_'.min(3, $limit, intdiv($ledger->workspace->term_limit, 7));
            $source = 'Local suggestion';
            if ((! $ledger->workspace->private_ai && config('services.openai.key'))) {
                Subscriptions::reserveAI($ledger->workspace);
                $choice = $assistant->negotiate(['overdue' => $bill->due_on < $ledger->today, 'partial' => $bill->paid > 0, 'requested_parts' => $current?->parts, 'requested_frequency' => $current?->cadence], array_keys($options));
                $source = 'OpenAI';
            }
            $input = $options[$choice] + ['previous' => $data['previous'], 'first_due' => now($ledger->workspace->timezone)->addWeek()->toDateString(), 'discount' => 0];
        }
        DB::transaction(function () use ($ledger, $invoice, $action, $data, $input, $source): void {
            $workspace = DB::table('workspaces')->lockForUpdate()->find($ledger->workspace->id);
            abort_unless($ledger->invoices()->lockForUpdate()->find($invoice), 404);
            $bill = $ledger->balances()->where('i.id', $invoice)->first();
            if (in_array($action, ['propose', 'suggest'], true)) {
                PaymentPlans::propose($workspace, $bill, $input, $source);
            } else {
                PaymentPlans::decide($workspace, $bill, (int) $data['previous'], $action);
            }
        }, 3);

        return to_route('negotiations', ['invoice' => $invoice])->with('status', match ($action) {
            'approve' => 'Offer approved. Share the invoice portal privately for customer acceptance.',
            'withdraw' => 'Proposal withdrawn.',
            default => 'Draft saved privately. Review each amount and date before approval.',
        });
    }
}
