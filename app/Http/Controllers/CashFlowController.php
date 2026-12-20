<?php

namespace App\Http\Controllers;

use App\Services\GlobalBank;
use App\Services\Ledger;
use App\Services\StatementReconciliation;
use App\Services\TransactionClassifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CashFlowController extends Controller
{
    public function index(Ledger $ledger, StatementReconciliation $bank, Request $request): View
    {
        $workspace = $ledger->workspace;
        $today = CarbonImmutable::parse($ledger->today);
        $start = $today->subDays(29)->toDateString();
        $query = $bank->entries($workspace->id);
        $summary = (clone $query)->whereBetween('posted_on', [$today->subDays(59)->toDateString(), $ledger->today])
            ->selectRaw('currency, sum(case when posted_on >= ? and amount>0 then amount else 0 end) as inflow,sum(case when posted_on >= ? and amount<0 then amount else 0 end) as outflow,sum(case when posted_on < ? then amount else 0 end) as previous', [$start, $start, $start])->groupBy('currency')->orderBy('currency')->get();
        $spending = (clone $query)->whereBetween('posted_on', [$start, $ledger->today])->where('amount', '<', 0)->selectRaw("currency,coalesce(category,'Other') as label,sum(amount) as spent")->groupBy('currency')->groupByRaw("coalesce(category,'Other')")->orderBy('spent')->get()->groupBy('currency');
        $categories = array_keys(TransactionClassifier::EXAMPLES);
        if ($request->boolean('review')) {
            $query->where(function (Builder $q): void {
                $q->whereNull('category')->orWhere('category', 'Other');
            });
        }
        $rows = $query->orderByDesc('posted_on')->orderByDesc('id')->simplePaginate(15)->withQueryString();

        return view('cash-flow', compact('workspace', 'start', 'summary', 'spending', 'rows', 'categories'));
    }

    public function categorize(Request $request, Ledger $ledger, StatementReconciliation $bank, int $entry): RedirectResponse
    {
        $category = $request->validate(['category' => 'required|in:'.implode(',', array_keys(TransactionClassifier::EXAMPLES))])['category'];
        $query = $bank->entries($ledger->workspace->id)->where('id', $entry);
        abort_unless((clone $query)->exists(), 404);
        $query->update(['category' => $category, 'classified_by' => 'owner', 'updated_at' => now()]);

        return back()->with('status', 'Category saved for this workspace.');
    }

    public function classify(Ledger $ledger, TransactionClassifier $model): RedirectResponse
    {
        $model->classify($ledger->workspace->id);

        return back()->with('status', 'Suggestions refreshed. Owner choices were preserved.');
    }

    public function manage(Request $request, Ledger $ledger, GlobalBank $bank, string $provider): RedirectResponse
    {
        abort_unless(isset(GlobalBank::NAMES[$provider]), 404);
        $input = $request->validate(['action' => 'required|in:sync,pause', 'consent' => 'accepted_if:action,sync', 'starts_on' => 'required_if:action,sync|date_format:Y-m-d|before_or_equal:'.min($ledger->today, now('UTC')->toDateString())]);
        if ($input['action'] === 'pause') {
            DB::table('bank_sources')->where('workspace_id', $ledger->workspace->id)->where('provider', $provider)->update(['state' => 'paused', 'updated_at' => now()]);
        } else {
            $bank->enable($ledger->workspace->id, $provider, $input['starts_on']);
        }

        return to_route('feeds')->with('status', 'Check the provider status and last successful import below.');
    }
}
