<?php

namespace App\Http\Controllers;

use App\Services\CashForecast;
use App\Services\Ledger;
use App\Services\Regional;
use App\Services\Subscriptions;
use App\Services\TransactionClassifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashPlanController extends Controller
{
    private function categories(): array
    {
        return array_values(array_diff(array_keys(TransactionClassifier::EXAMPLES), ['Transfer']));
    }

    public function index(Request $request, Ledger $ledger, CashForecast $forecast): View
    {
        $workspace = $ledger->workspace;
        $currency = $request->validate(['currency' => ['sometimes', Rule::in(Regional::CURRENCIES)]])['currency'] ?? $workspace->currency;
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $categories = $this->categories();
        $expenses = DB::table('cash_expenses')->where($scope)->orderByRaw("case when state='planned' then 0 else 1 end")->orderBy('due_on')->orderBy('id')->simplePaginate(12)->withQueryString();
        $editing = null;
        $debits = collect();
        if ($request->filled('edit')) {
            $editing = DB::table('cash_expenses')->where($scope)->where('state', 'planned')->find($request->integer('edit'));
            abort_unless($editing, 404);
            $debits = DB::table('bank_entries')->where($scope)->where('amount', -$editing->amount)->where('posted_on', '<=', $ledger->today)
                ->whereNotIn('id', DB::table('cash_expenses')->whereNotNull('entry_id')->select('entry_id'))->orderByDesc('posted_on')->get(['id', 'posted_on', 'description', 'account', 'transaction_id']);
        }
        $today = $ledger->today;

        return view('cash-plan', compact('workspace', 'currency', 'categories', 'expenses', 'editing', 'debits', 'today') + $forecast->build($ledger, $currency));
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $input = $request->validate([
            'currency' => ['required', Rule::in(Regional::CURRENCIES)],
            'action' => 'required|in:position,budget,expense,cancel,link,remove',
            'category' => ['required_if:action,budget,expense,remove', Rule::in($this->categories())],
            'amount' => 'required_if:action,budget,expense|string',
            'balance' => ['required_if:action,position', 'string', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/D'],
            'reserve' => ['required_if:action,position', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'],
            'due_on' => 'required_if:action,expense|date_format:Y-m-d',
            'label' => 'required_if:action,expense|string|max:120',
            'expense' => 'required_if:action,cancel,link|integer|min:1',
            'entry' => 'required_if:action,link|integer|min:1',
            'confirm' => 'accepted_if:action,link,cancel,remove',
        ]);
        $currency = $input['currency'];
        $scope = ['workspace_id' => $ledger->workspace->id, 'currency' => $currency];
        DB::transaction(function () use ($input, $scope, $ledger, $currency): void {
            Subscriptions::lock($scope['workspace_id']);
            $action = $input['action'];
            if ($action === 'position') {
                $minor = static fn (string $value): int => preg_match('/[1-9]/', $value) ? Ledger::minor(ltrim($value, '-'), $currency) * (str_starts_with($value, '-') ? -1 : 1) : 0;
                DB::table('cash_positions')->upsert([$scope + ['balance' => $minor($input['balance']), 'reserve' => $minor($input['reserve']), 'as_of' => $ledger->today, 'created_at' => now(), 'updated_at' => now()]], ['workspace_id', 'currency'], ['balance', 'reserve', 'as_of', 'updated_at']);

                return;
            }
            if (in_array($action, ['budget', 'remove'], true)) {
                $key = $scope + ['month' => substr($ledger->today, 0, 7).'-01', 'category' => $input['category']];
                if ($action === 'remove') {
                    DB::table('cash_budgets')->where($key)->delete();
                } else {
                    DB::table('cash_budgets')->upsert([$key + ['amount' => Ledger::minor($input['amount'], $currency), 'created_at' => now(), 'updated_at' => now()]], array_keys($key), ['amount', 'updated_at']);
                }

                return;
            }
            $expense = DB::table('cash_expenses')->where($scope)->where('state', 'planned');
            if (isset($input['expense'])) {
                $expense->where('id', $input['expense']);
                $row = (clone $expense)->lockForUpdate()->first();
                abort_unless($row, 404);
            }
            if ($action === 'expense') {
                $values = ['label' => $input['label'], 'category' => $input['category'], 'amount' => Ledger::minor($input['amount'], $currency), 'due_on' => $input['due_on'], 'updated_at' => now()];
                if (isset($row)) {
                    $expense->update($values);
                } else {
                    DB::table('cash_expenses')->insert($scope + $values + ['created_at' => now()]);
                }

                return;
            }
            if ($action === 'cancel') {
                $expense->update(['state' => 'cancelled', 'updated_at' => now()]);

                return;
            }
            $entry = DB::table('bank_entries')->where($scope)->where('amount', -$row->amount)->where('posted_on', '<=', $ledger->today)->where('id', $input['entry']);
            $debit = (clone $entry)->lockForUpdate()->first();
            if (! $debit || DB::table('cash_expenses')->where('entry_id', $input['entry'])->exists()) {
                throw ValidationException::withMessages(['entry' => 'Select an unused debit for this exact amount and currency.']);
            }
            $entry->update(['category' => $row->category, 'classified_by' => 'owner', 'updated_at' => now()]);
            $expense->update(['state' => 'posted', 'entry_id' => $debit->id, 'updated_at' => now()]);
        }, 3);

        return to_route('cash.plan', ['currency' => $currency])->with('status', 'Cash plan updated.');
    }
}
