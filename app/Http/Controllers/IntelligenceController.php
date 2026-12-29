<?php

namespace App\Http\Controllers;

use App\Services\CollectionIntelligence;
use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IntelligenceController extends Controller
{
    public function index(Request $request, Ledger $ledger, CollectionIntelligence $service): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $currencies = $ledger->invoices()->distinct()->orderBy('currency')->pluck('currency')->all() ?: [$workspace->currency];
        $groups = CollectionIntelligence::GROUPS;
        $filters = $request->validate(['currency' => ['sometimes', 'string', Rule::in($currencies)], 'group' => ['sometimes', 'string', Rule::in(array_keys($groups))], 'page' => 'sometimes|integer|min:1|max:100000']);
        $currency = $filters['currency'] ?? (in_array($workspace->currency, $currencies, true) ? $workspace->currency : $currencies[0]);
        $group = $filters['group'] ?? 'all';
        $queue = $service->queue($ledger, $currency);
        $counts = $queue->countBy('group');
        $counts['all'] = $queue->count();
        $end = CarbonImmutable::parse($today, 'UTC')->addDays(6)->toDateString();
        $promised = $queue->where('forecastable', true)->whereBetween('promiseDate', [$today, $end])->sum('promised');
        $estimated = $queue->whereBetween('expected', [$today, $end])->sum('estimated');
        $filtered = $group === 'all' ? $queue : $queue->where('group', $group);
        $page = (int) ($filters['page'] ?? 1);
        $rows = new LengthAwarePaginator($filtered->values()->forPage($page, 10), $filtered->count(), 10, $page, ['path' => route('intelligence'), 'query' => compact('currency', 'group')]);
        $strategy = $request->session()->get('intelligence_strategy');

        return view('intelligence', compact('workspace', 'today', 'currencies', 'currency', 'group', 'groups', 'counts', 'rows', 'promised', 'estimated', 'end', 'strategy'));
    }

    public function strategy(Request $request, Ledger $ledger, CollectionIntelligence $service, RecoveryAssistant $assistant, int $invoice): RedirectResponse
    {
        $bill = $ledger->invoices()->find($invoice);
        abort_unless($bill, 404);
        $input = $request->validate(['fingerprint' => 'required|string|size:64', 'page' => 'required|integer|min:1|max:100000', 'group' => 'required|in:all,follow']);
        $row = $service->queue($ledger, $bill->currency, $invoice)->get($invoice);
        if (! $row || $row['group'] !== 'follow' || $row['fingerprint'] !== $input['fingerprint']) {
            throw ValidationException::withMessages(['strategy' => 'The invoice changed or requires review. Refresh your priorities.']);
        }
        if (! (! $ledger->workspace->private_ai && config('services.openai.key'))) {
            throw ValidationException::withMessages(['strategy' => 'AI is offline. The local recommendations remain available.']);
        }
        Subscriptions::reserveAI($ledger->workspace);
        $strategy = $assistant->strategy($row['facts'], $row['choices']);
        $url = route('intelligence', ['currency' => $bill->currency, 'group' => $input['group'], 'page' => $input['page']]);

        return redirect($url.'#bill-'.$invoice)->with('intelligence_strategy', $strategy + ['fingerprint' => $row['fingerprint']]);
    }
}
