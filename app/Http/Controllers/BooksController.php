<?php

namespace App\Http\Controllers;

use App\Services\Books;
use App\Services\Ledger;
use App\Services\ListPages;
use App\Services\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BooksController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $current = (int) substr($today, 0, 4);
        $input = $request->validate(['currency' => ['sometimes', Rule::in(Regional::CURRENCIES)], 'year' => 'sometimes|integer|min:1900|max:'.$current]);
        $year = (int) ($input['year'] ?? $current);
        $currency = $input['currency'] ?? $workspace->currency;
        $books = new Books($ledger, $currency);
        $orders = ListPages::slice($books->orders(), 'supplier_page');
        $report = $books->report($year);
        $journal = ListPages::slice(collect($report['statement']['journal'])->reverse(), 'journal_page', 25);
        $manual = Books::MANUAL;
        $currencies = Regional::CURRENCIES;

        return view('books', compact('workspace', 'today', 'current', 'year', 'currency', 'orders', 'manual', 'currencies', 'journal') + $report);
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $current = (int) substr($ledger->today, 0, 4);
        $input = $request->validate(['kind' => 'required|in:close,journal,payment,return', 'currency' => ['required', Rule::in(Regional::CURRENCIES)]]);
        $currency = $input['currency'];
        $books = new Books($ledger, $currency);
        if ($input['kind'] === 'close') {
            $year = (int) $request->validate(['year' => 'required|integer|min:1900|max:'.($current - 1), 'confirm' => 'accepted'])['year'];
            $books->close($year);
        } else {
            $rules = match ($input['kind']) {
                'journal' => ['debit' => ['required', Rule::in(Books::MANUAL)], 'credit' => ['required', 'different:debit', Rule::in(Books::MANUAL)], 'amount' => 'required|string'],
                'payment' => ['order_id' => 'required|integer|min:1', 'amount' => 'required|string'],
                'return' => ['order_id' => 'required|integer|min:1', 'line_id' => 'required|integer|min:1', 'quantity' => 'required|integer|min:1|max:9999'],
            };
            $data = $request->validate(['reference' => 'required|string|alpha_dash:ascii|max:60', 'posted_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.$ledger->today] + $rules);
            $books->post($input + $data);
            $year = (int) substr($data['posted_on'], 0, 4);
        }

        return to_route('books', compact('currency', 'year'))->with('status', $input['kind'] === 'close' ? 'Year closed.' : 'Entry recorded.');
    }
}
