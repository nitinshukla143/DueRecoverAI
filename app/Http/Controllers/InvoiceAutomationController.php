<?php

namespace App\Http\Controllers;

use App\Services\InvoiceAutomation;
use App\Services\Ledger;
use App\Services\Regional;
use App\Services\Subscriptions;
use Dompdf\Dompdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceAutomationController extends Controller
{
    private function statements(Ledger $ledger): Builder
    {
        return DB::table('monthly_statements as s')->join('customer_policies as p', 'p.id', '=', 's.policy_id')
            ->join('workspace_customers as c', 'c.id', '=', 'p.customer_id')->where('c.workspace_id', $ledger->workspace->id);
    }

    public function index(Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $customers = $ledger->customers()->orderBy('name')->get(['id', 'name']);
        $templates = DB::table('invoice_templates as t')->join('workspace_customers as c', 'c.id', '=', 't.customer_id')
            ->where('t.workspace_id', $workspace->id)->where('c.workspace_id', $workspace->id)->latest('t.id')->paginate(10, ['t.*', 'c.name as customer'], 'template_page');
        $policies = DB::table('customer_policies as p')->join('workspace_customers as c', 'c.id', '=', 'p.customer_id')
            ->where('c.workspace_id', $workspace->id)->orderBy('c.id')->orderBy('p.id')->paginate(10, ['p.*', 'c.name'], 'policy_page');
        $statements = $this->statements($ledger)->latest('s.id')->paginate(12, ['s.id', 's.period', 'p.currency', 'c.name']);
        $performance = $this->performance($ledger);
        $fees = $ledger->invoices()->whereNotNull('fee_on')->whereNotIn('id', $ledger->invoices()->whereNotNull('fee_for')->select('fee_for'))->whereIn('id', DB::query()->fromSub($ledger->balances(), 'b')->where('balance', '>', 0)->select('id'))->orderBy('fee_on')->paginate(12, ['id', 'number', 'late_fee', 'currency', 'fee_on'], 'fees');

        return view('invoice-automation', compact('workspace', 'today', 'customers', 'templates', 'policies', 'statements', 'performance', 'fees'));
    }

    private function performance(Ledger $ledger): Collection
    {
        $today = $ledger->today;

        return DB::query()->fromSub($ledger->balances(), 'b')->groupBy('currency')->orderBy('currency')
            ->selectRaw('currency,count(*) as issued,sum(total) as billed,sum(paid) as collected,sum(settlement_credit) as credits,sum(balance) as outstanding,sum(case when due_on < ? and balance>0 then balance else 0 end) as overdue', [$today])->get();
    }

    public function report(Ledger $ledger): Response
    {
        $pdf = new Dompdf;
        $pdf->loadHtml(view('invoice-summary', ['performance' => $this->performance($ledger), 'printWorkspace' => $ledger->workspace->name, 'today' => $ledger->today])->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="collection-performance.pdf"']);
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $workspace = $ledger->workspace;
        $action = $request->validate(['action' => 'required|in:create,issue,pause,policy,run,waive'])['action'];
        if ($action === 'run') {
            $blocked = InvoiceAutomation::run($ledger);

            return back()->with('status', "Run finished. $blocked blocked by invoice validation or limits.");
        }
        if ($action === 'waive') {
            $id = $request->integer('invoice');
            DB::transaction(function () use ($ledger, $id): void {
                $bill = $ledger->invoices()->lockForUpdate()->find($id);
                abort_unless($bill && $bill->fee_on, 404);
                abort_if($ledger->invoices()->where('fee_for', $id)->exists(), 409);
                $ledger->invoices()->where('id', $id)->update(['fee_on' => null, 'late_fee' => 0, 'updated_at' => now()]);
            });

            return back()->with('status', 'Pending fee waived.');
        }
        if ($action === 'issue') {
            $invoice = InvoiceAutomation::issue($ledger, $request->integer('template'), false);

            return to_route('invoices.show', $invoice);
        }
        if ($action === 'pause') {
            $row = DB::table('invoice_templates')->where('workspace_id', $workspace->id)->where('id', $request->integer('template'));
            abort_unless($row->exists(), 404);
            $row->update(['next_on' => null, 'issue' => null, 'updated_at' => now()]);

            return back()->with('status', 'Monthly billing stopped. Existing invoices retain their terms.');
        }
        $scope = $request->validate(['customer_id' => ['required', 'integer', Rule::exists('workspace_customers', 'id')->where('workspace_id', $workspace->id)], 'currency' => ['required', Rule::in(Regional::CURRENCIES)]]);
        $currency = $scope['currency'];
        if ($action === 'policy') {
            $request->validate(['credit_limit' => 'present|nullable|string|max:16', 'statements' => 'sometimes|boolean']);
            $limit = $request->filled('credit_limit') ? Ledger::minor($request->input('credit_limit'), $currency) : null;
            DB::transaction(function () use ($scope, $workspace, $limit, $request): void {
                Subscriptions::lock($workspace->id);
                DB::table('customer_policies')->updateOrInsert($scope, ['credit_limit' => $limit, 'statements' => $request->boolean('statements')]);
            });

            return back()->with('status', 'Customer policy saved.');
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('invoice_templates', 'name')->where('workspace_id', $workspace->id)],
            'description' => 'required|string|max:255', 'amount' => 'required|string|max:16', 'terms' => 'required|integer|between:1,365', 'start_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$ledger->today],
            'monthly' => 'sometimes|boolean', 'discount' => 'nullable|string|max:16', 'early_days' => 'required|integer|min:0|lt:terms', 'fee' => 'nullable|string|max:16', 'grace' => 'required|integer|between:0,365', 'agreed' => 'required_with:fee,discount|accepted_if:monthly,1']);
        if (($request->filled('fee') || $request->filled('discount') || $request->boolean('monthly')) && ! $request->boolean('agreed')) {
            throw ValidationException::withMessages(['agreed' => 'Confirm the agreed billing terms.']);
        }
        foreach (['amount', 'discount', 'fee'] as $field) {
            $data[$field] = $request->filled($field) ? Ledger::minor($data[$field], $currency) : 0;
        }
        if ($data['discount'] >= $data['amount'] || $data['fee'] > $data['amount']) {
            throw ValidationException::withMessages(['amount' => 'Discount must be smaller than the invoice and the fee cannot exceed it.']);
        }
        unset($data['monthly'],$data['agreed']);
        DB::table('invoice_templates')->insert($scope + $data + ['next_on' => $request->boolean('monthly') ? $data['start_on'] : null, 'workspace_id' => $workspace->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Template saved. Scheduled runs do not email or charge customers.');
    }

    public function statement(Ledger $ledger, int $statement): Response
    {
        $statement = $this->statements($ledger)->where('s.id', $statement)->first(['s.*', 'c.name as customer']);
        abort_unless($statement, 404);
        $snapshot = json_decode(Crypt::decryptString($statement->snapshot), false, flags: JSON_THROW_ON_ERROR);
        $statement->business = $snapshot->business;
        $statement->customer = $snapshot->customer;
        $rows = collect($snapshot->rows);
        foreach ($rows as $row) {
            $row->business = $statement->business;
        }
        $pdf = new Dompdf;
        $pdf->loadHtml(view('customer-statement', compact('rows', 'statement'))->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="statement-'.$statement->id.'.pdf"']);
    }
}
