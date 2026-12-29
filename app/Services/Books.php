<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Books
{
    public const MANUAL = ['Service costs payable', 'Cash', 'Capital', 'Operating expenses', 'Other income', 'Equipment', 'Loans', 'Input GST', 'Input VAT'];

    private const ASSETS = ['Cash', 'Receivables', 'Inventory', 'Equipment', 'Input GST', 'Input VAT'];

    private const LIABILITIES = ['Payables', 'Loans', 'GST', 'VAT', 'Service costs payable'];

    private const INCOME = ['Sales', 'Other income'];

    private const EXPENSES = ['Cost of sales', 'Operating expenses', 'Settlement credits', 'Purchase variance'];

    public function __construct(private Ledger $ledger, private string $currency) {}

    private function scope(): array
    {
        return ['workspace_id' => $this->ledger->workspace->id, 'currency' => $this->currency];
    }

    private function entries(): Builder
    {
        return DB::table('book_entries')->where($this->scope());
    }

    public function orderPage(): LengthAwarePaginator
    {
        $ids = DB::table('purchase_orders as p')->where('p.workspace_id', $this->ledger->workspace->id)->where('p.status', 'received')
            ->whereIn('p.id', DB::table('inventory_lines as l')->join('inventory_items as i', 'i.id', '=', 'l.item_id')->where('i.currency', $this->currency)->where('i.workspace_id', $this->ledger->workspace->id)->select('l.order_id'))
            ->latest('p.id')->paginate(15, ['p.id'], 'supplier_page');

        return $ids->setCollection($this->orders($ids->pluck('id')->all()));
    }

    private function orders(array $ids): Collection
    {
        $orders = DB::table('purchase_orders as p')->join('inventory_suppliers as s', 's.id', '=', 'p.supplier_id')
            ->join('inventory_lines as l', 'l.order_id', '=', 'p.id')->join('inventory_items as i', 'i.id', '=', 'l.item_id')
            ->where('p.workspace_id', $this->ledger->workspace->id)->where('p.status', 'received')->where('i.currency', $this->currency)
            ->whereIn('p.id', $ids)->orderByDesc('p.id')->orderBy('l.id')->get(['p.id', 'p.reference', 'p.updated_at', 's.name', 'l.id as line', 'l.quantity', 'l.cost', 'l.unit_price', 'i.sku'])->groupBy('id');
        $posted = $this->entries()->whereNotNull('order_id')->whereIn('order_id', $ids)->get()->groupBy('order_id');

        return $orders->map(function (Collection $lines, int $id) use ($posted): array {
            $first = $lines->first();
            $activity = $posted->get($id, collect());
            $date = CarbonImmutable::parse($first->updated_at, 'UTC')->setTimezone($this->ledger->workspace->timezone)->toDateString();

            return ['date' => $date, 'label' => $first->reference.' · '.$first->name, 'lines' => $lines, 'total' => $lines->sum('cost'), 'due' => $lines->sum('cost') - $activity->sum('amount'), 'activity' => $activity];
        });
    }

    public function post(array $data): void
    {
        DB::transaction(function () use ($data): void {
            Subscriptions::lock($this->ledger->workspace->id);
            $year = (int) substr($data['posted_on'], 0, 4);
            $this->ensureOpen($year);
            $entry = $this->scope() + ['posted_on' => $data['posted_on'], 'reference' => strtoupper($data['reference']), 'kind' => $data['kind']];
            if (DB::table('book_entries')->where('workspace_id', $entry['workspace_id'])->where('reference', $entry['reference'])->exists()) {
                throw ValidationException::withMessages(['reference' => 'Use a unique posting reference.']);
            }
            if ($data['kind'] === 'journal') {
                $entry += ['amount' => Ledger::minor($data['amount'], $this->currency), 'debit' => $data['debit'], 'credit' => $data['credit']];
            } else {
                $order = $this->orders([$data['order_id']])->get($data['order_id']);
                abort_unless($order, 404);
                if ($data['posted_on'] < $order['date'] || $data['posted_on'] < ($order['activity']->max('posted_on') ?? $order['date'])) {
                    throw ValidationException::withMessages(['posted_on' => 'Use the receipt date or later, after any prior postings.']);
                }
                $entry += ['order_id' => $data['order_id'], 'debit' => 'Payables'];
                if ($data['kind'] === 'return') {
                    $entry += $this->returnStock($order, $data);
                } else {
                    $entry += ['amount' => Ledger::minor($data['amount'], $this->currency), 'credit' => 'Cash'];
                }
                if ($entry['amount'] > $order['due']) {
                    throw ValidationException::withMessages(['amount' => 'Posting exceeds the unpaid order balance.']);
                }
            }
            DB::table('book_entries')->insert($entry);
        });
    }

    private function returnStock(array $order, array $data): array
    {
        $line = $order['lines']->firstWhere('line', $data['line_id']);
        abort_unless($line, 404);
        $item = (new Inventory($this->ledger))->scoped()->where('sku', $line->sku)->lockForUpdate()->first();
        $qty = (int) $data['quantity'];
        $returned = $order['activity']->where('line_id', $line->line)->sum('quantity');
        if ($qty > $item->stock || $qty + $returned > $line->quantity || $data['posted_on'] !== $this->ledger->today) {
            throw ValidationException::withMessages(['quantity' => 'Return available units today, within the original purchase quantity.']);
        }
        $cost = Inventory::allocatedCost($item->stock_value, $item->stock, $qty);
        DB::table('inventory_items')->where('id', $item->id)->update(['stock' => $item->stock - $qty, 'stock_value' => $item->stock_value - $cost]);

        return ['credit' => 'Inventory', 'amount' => $line->unit_price * $qty, 'quantity' => $qty, 'line_id' => $line->line, 'stock_cost' => $cost];
    }

    private function ensureOpen(int $year): void
    {
        if (DB::table('book_closes')->where($this->scope())->where('year', '>=', $year)->exists()) {
            throw ValidationException::withMessages(['year' => 'This year is closed.']);
        }
    }

    public function close(int $year): void
    {
        DB::transaction(function () use ($year): void {
            Subscriptions::lock($this->ledger->workspace->id);
            $this->ensureOpen($year);
            $report = $this->report($year);
            if ($report['drift']) {
                throw ValidationException::withMessages(['year' => 'Review changes to closed sources before closing another year.']);
            }
            DB::table('book_closes')->insert($this->scope() + ['year' => $year, 'closed_at' => now(), 'snapshot' => json_encode($report['statement'], JSON_THROW_ON_ERROR)]);
        });
    }

    public function report(int $year): array
    {
        $rows = $this->journal($year);
        $close = DB::table('book_closes')->where($this->scope())->where('year', '<=', $year)->orderByDesc('year')->first();
        $statement = $this->statement($rows, $year);
        $closed = $close && $close->year == $year;
        $drift = false;
        if ($close) {
            $saved = json_decode($close->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $drift = $saved != $this->statement($rows, $close->year);
            if ($closed) {
                $statement = $saved;
            }
        }
        $locked = DB::table('book_closes')->where($this->scope())->where('year', '>=', $year)->exists();

        return compact('statement', 'closed', 'locked', 'drift');
    }

    private function statement(Collection $rows, int $year): array
    {
        $balances = array_fill_keys(array_merge(self::ASSETS, self::LIABILITIES, self::INCOME, self::EXPENSES, ['Capital', 'Retained earnings']), 0);
        $journal = [];
        $nominal = array_merge(self::INCOME, self::EXPENSES);
        foreach ($rows as $row) {
            $period = (int) substr($row['date'], 0, 4);
            if ($period > $year) {
                continue;
            }
            if ($period === $year) {
                $journal[] = $row;
            }
            foreach (['debit' => 1, 'credit' => -1] as $side => $sign) {
                $account = $row[$side];
                if ($period < $year && in_array($account, $nominal, true)) {
                    $account = 'Retained earnings';
                }
                $balances[$account] += $sign * $row['amount'];
            }
        }
        $sum = fn (array $accounts): int => array_sum(array_intersect_key($balances, array_flip($accounts)));
        $assets = $sum(self::ASSETS);
        $liabilities = -$sum(self::LIABILITIES);
        $income = -$sum(self::INCOME);
        $expense = $sum(self::EXPENSES);
        $profit = $income - $expense;
        $equity = $profit - $balances['Capital'] - $balances['Retained earnings'];
        $tax = [];
        foreach (['GST', 'VAT', 'Input GST', 'Input VAT'] as $account) {
            $tax[$account] = 0;
            foreach ($journal as $row) {
                $tax[$account] += ($row['debit'] === $account ? 1 : 0) * $row['amount'] - ($row['credit'] === $account ? 1 : 0) * $row['amount'];
            }
        }

        return compact('balances', 'journal', 'assets', 'liabilities', 'income', 'expense', 'profit', 'equity', 'tax');
    }

    private function journal(int $year): Collection
    {
        $rows = collect();
        $add = function (string $date, string $reference, string $debit, string $credit, int $amount) use ($rows): void {
            if ($amount < 0) {
                [$debit,$credit] = [$credit, $debit];
                $amount = -$amount;
            }
            if ($amount) {
                $rows->push(compact('date', 'reference', 'debit', 'credit', 'amount'));
            }
        };
        $end = $year.'-12-31';
        $invoices = $this->ledger->invoices()->where('currency', $this->currency);
        foreach ((clone $invoices)->where('issued_on', '<=', $end)->orderBy('id')->cursor() as $invoice) {
            $add($invoice->issued_on, $invoice->number, 'Receivables', 'Sales', $invoice->total - $invoice->tax_amount);
            $add($invoice->issued_on, $invoice->number, 'Receivables', $invoice->tax_type, $invoice->tax_amount);
            $add($invoice->issued_on, $invoice->number, 'Settlement credits', 'Receivables', $invoice->settlement_credit);
        }
        foreach (DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->whereIn('i.id', (clone $invoices)->select('id'))->where('p.paid_on', '<=', $end)->orderBy('p.id')->select(['p.paid_on', 'i.number', 'p.amount'])->cursor() as $payment) {
            $add($payment->paid_on, $payment->number, 'Cash', 'Receivables', $payment->amount);
        }
        foreach (DB::table('inventory_lines as l')->join('workspace_invoices as i', 'i.id', '=', 'l.invoice_id')->join('inventory_items as t', 't.id', '=', 'l.item_id')->whereIn('i.id', $invoices->select('id'))->orderBy('l.id')->select(['i.number', 'i.issued_on', 't.kind', 'l.cost'])->cursor() as $line) {
            $add($line->issued_on, $line->number, 'Cost of sales', $line->kind === 'product' ? 'Inventory' : 'Service costs payable', $line->cost);
        }
        $receipts = DB::table('purchase_orders as p')->join('inventory_lines as l', 'l.order_id', '=', 'p.id')->join('inventory_items as i', 'i.id', '=', 'l.item_id')
            ->where('p.workspace_id', $this->ledger->workspace->id)->whereColumn('i.workspace_id', 'p.workspace_id')->where('p.status', 'received')->where('i.currency', $this->currency)
            ->groupBy('p.id', 'p.reference', 'p.updated_at')->orderByDesc('p.id')->selectRaw('p.reference,p.updated_at,sum(l.cost) as total');
        foreach ($receipts->cursor() as $order) {
            $date = CarbonImmutable::parse($order->updated_at, 'UTC')->setTimezone($this->ledger->workspace->timezone)->toDateString();
            $add($date, $order->reference, 'Inventory', 'Payables', (int) $order->total);
        }
        foreach (DB::table('cash_expenses as e')->join('bank_entries as b', 'b.id', '=', 'e.entry_id')->where('e.workspace_id', $this->ledger->workspace->id)->whereColumn('e.workspace_id', 'b.workspace_id')->where('e.currency', $this->currency)->where('e.state', 'posted')->where('b.posted_on', '<=', $end)->orderBy('e.id')->select(['e.id', 'e.amount', 'b.posted_on'])->cursor() as $expense) {
            $add($expense->posted_on, 'Expense #'.$expense->id, 'Operating expenses', 'Cash', $expense->amount);
        }
        foreach ($this->entries()->where('posted_on', '<=', $end)->orderBy('id')->cursor() as $entry) {
            $add($entry->posted_on, $entry->reference, $entry->debit, $entry->credit, $entry->amount);
            if ($entry->kind === 'return') {
                $add($entry->posted_on, $entry->reference, 'Purchase variance', 'Inventory', $entry->stock_cost - $entry->amount);
            }
        }

        return $rows->sortBy('date');
    }
}
