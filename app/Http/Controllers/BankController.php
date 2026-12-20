<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\StatementReconciliation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankController extends Controller
{
    public function __construct(private StatementReconciliation $bank) {}

    private function filters(Request $request): array
    {
        return $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''), 'account' => 'nullable|string|max:40', 'state' => 'nullable|in:pending,automatic,manual,held,review']);
    }

    private function rows(int $workspace, array $filters): Builder
    {
        $query = $this->bank->entries($workspace);
        foreach (['account', 'state', 'from', 'to'] as $key) {
            if (filled($filters[$key] ?? null)) {
                match ($key) {
                    'from' => $query->where('posted_on', '>=', $filters[$key]),
                    'to' => $query->where('posted_on', '<=', $filters[$key]),
                    default => $query->where($key, $filters[$key]),
                };
            }
        }

        return $query;
    }

    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $filters = $this->filters($request);
        $query = $this->rows($workspace->id, $filters);
        $accounts = $this->bank->entries($workspace->id)->distinct()->orderBy('account')->pluck('account');
        $totals = (clone $query)->selectRaw("currency,sum(case when amount>0 then amount else 0 end) as deposits,sum(case when amount<0 then amount else 0 end) as debits,sum(fee) as fees,sum(amount) as net,sum(case when state in ('manual','automatic') then amount else 0 end) as settled,sum(case when state in ('manual','automatic') then 0 else 1 end) as unresolved")->groupBy('currency')->orderBy('currency')->get();
        $entries = $query->orderByDesc('posted_on')->orderByDesc('id')->simplePaginate(15)->withQueryString();
        $links = DB::table('bank_links')->whereIn('entry_id', $entries->pluck('id'))->get()->groupBy('entry_id');
        $selected = null;
        $options = collect();
        if ($request->filled('entry')) {
            $selected = $this->bank->entries($workspace->id)->whereIn('state', ['pending', 'held'])->find($request->integer('entry'));
            abort_unless($selected, 404);
            $options = $this->bank->available($workspace->id)->where('currency', $selected->currency)->where('paid_on', '<=', $selected->posted_on)->sortByDesc('paid_on');
        }

        return view('bank', compact('workspace', 'filters', 'accounts', 'totals', 'entries', 'links', 'selected', 'options'));
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $input = $request->validate(['file' => 'required|file|extensions:csv,xlsx|max:2048', 'account' => ['required', 'regex:/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/D']]);
        $count = $this->bank->import($request->file('file'), $ledger, strtoupper($input['account']));

        return to_route('bank')->with('status', "$count new transactions imported. Matching complete.");
    }

    public function match(Ledger $ledger): RedirectResponse
    {
        $count = $this->bank->match($ledger->workspace->id);

        return to_route('bank')->with('status', "$count additional settlements matched.");
    }

    public function resolve(Request $request, Ledger $ledger, int $entry): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:match,unlink', 'confirm' => 'accepted', 'sources' => 'required_if:action,match|array|min:1|max:100', 'sources.*' => 'required|string|distinct|max:50']);
        $this->bank->resolve($ledger->workspace->id, $entry, $request->user()->id, $data['action'] === 'unlink' ? [] : $data['sources']);

        return to_route('bank')->with('status', 'Settlement updated. Invoice receipts are unchanged.');
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[\s\p{C}]*[=+@-]/u', $value) ? "'".$value : $value;
    }

    public function outstanding(Ledger $ledger): StreamedResponse
    {
        $available = $this->bank->available($ledger->workspace->id);

        return response()->streamDownload(function () use ($available): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['source', 'reference', 'invoice', 'currency', 'amount'], escape: '');
            foreach ($available as $row) {
                $amount = ($row->amount < 0 ? '-' : '').Ledger::format(abs((int) $row->amount), $row->currency, false);
                fputcsv($out, [$row->source, $this->safeCell($row->reference), $this->safeCell($row->number), $row->currency, $amount], escape: '');
            }
            fclose($out);
        }, 'unlinked-ledger.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request, Ledger $ledger): StreamedResponse
    {
        $template = $request->boolean('template');
        $query = $this->rows($ledger->workspace->id, $this->filters($request));

        return response()->streamDownload(function () use ($query, $template): void {
            $out = fopen('php://output', 'wb');
            $columns = StatementReconciliation::HEADER;
            if (! $template) {
                $columns = array_merge($columns, ['account', 'state', 'matched_utc', 'sources', 'category', 'classified_by']);
            }
            fputcsv($out, $columns, escape: '');
            if (! $template) {
                $query->chunkById(250, function ($rows) use ($out): void {
                    $links = DB::table('bank_links')->whereIn('entry_id', $rows->pluck('id'))->get()->groupBy('entry_id');
                    foreach ($rows as $row) {
                        $source = $links->get($row->id, collect())->map(fn (object $item): string => $item->source.' '.$item->reference)->implode(' | ');
                        fputcsv($out, [$row->transaction_id, $this->safeCell($row->reference), $row->currency, ($row->amount < 0 ? '-' : '').Ledger::format(abs($row->amount), $row->currency, false), $row->posted_on, Ledger::format($row->fee, $row->currency, false), $this->safeCell($row->description), $row->account, $row->state, $row->matched_at, $source, $row->category, $row->classified_by], escape: '');
                    }
                });
            }
            fclose($out);
        }, $template ? 'bank-template.csv' : 'bank-settlements.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
