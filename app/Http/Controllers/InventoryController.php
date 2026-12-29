<?php

namespace App\Http\Controllers;

use App\Services\Inventory;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Ledger $ledger): View
    {
        $inventory = new Inventory($ledger);
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $history = DB::table('inventory_lines as l')->join('workspace_invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('i.workspace_id', $workspace->id)->latest('l.id')->paginate(15, ['i.number', 'i.issued_on', 'l.invoice_id', 'l.item_id', 'l.quantity', 'l.unit_price', 'l.cost'], 'sales_page');
        $catalogRows = $inventory->scoped()->orderBy('name')->orderBy('id')->paginate(15, ['*'], 'catalog_page');
        $supplierRows = $inventory->scoped('inventory_suppliers')->orderBy('name')->orderBy('id')->paginate(15, ['*'], 'supplier_page');
        $orders = $inventory->scoped('purchase_orders')->latest('id')->paginate(15);
        $lines = DB::table('inventory_lines')->whereIn('order_id', $orders->pluck('id'))->get();
        $byId = $inventory->scoped()->whereIn('id', $lines->pluck('item_id')->merge($history->pluck('item_id')))->get(['id', 'sku', 'currency'])->keyBy('id');
        $lines = $lines->groupBy('order_id');
        $orderSuppliers = $inventory->scoped('inventory_suppliers')->whereIn('id', $orders->pluck('supplier_id'))->pluck('name', 'id');
        $sold = DB::table('inventory_lines as l')->whereIn('l.invoice_id', $ledger->invoices()->select('id'));
        $sales = (clone $sold)->whereIn('l.item_id', $catalogRows->pluck('id'))->selectRaw('item_id, sum(quantity) as units, sum(quantity * unit_price) as billed, sum(cost) as costs')->groupBy('item_id')->get()->keyBy('item_id');
        $totals = $sold->join('inventory_items as i', 'i.id', '=', 'l.item_id')->where('i.workspace_id', $workspace->id)->groupBy('i.currency')->selectRaw('i.currency, sum(l.quantity * l.unit_price) as billed, sum(l.cost) as costs')->get()->keyBy('currency');
        $stock = $inventory->scoped()->groupBy('currency')->selectRaw('currency,sum(stock_value) as amount')->pluck('amount', 'currency');
        $low = $inventory->low()->orderBy('id')->paginate(15, ['sku'], 'low_page');
        $options = [];
        foreach (['products', 'items', 'customers', 'suppliers'] as $key) {
            $query = match ($key) {
                'customers' => $ledger->customers(),
                'suppliers' => $inventory->scoped('inventory_suppliers'),
                default => $inventory->scoped()->where('currency', $workspace->currency)->when($key === 'products', fn ($items) => $items->where('kind', 'product')),
            };
            $columns = in_array($key, ['products', 'items']) ? ['id', 'name', 'sku', 'price', 'currency'] : ['id', 'name', 'email'];
            $options[$key] = $query->orderBy('name')->orderBy('id')->paginate(50, $columns, $key.'_page');
        }

        return view('inventory', compact('options', 'stock', 'totals', 'low', 'byId', 'orderSuppliers', 'catalogRows', 'supplierRows', 'history', 'workspace', 'today', 'orders', 'lines', 'sales'));
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:pricing,item,supplier,purchase,invoice,receive,cancel'])['action'];
        $rules = match ($action) {
            'item' => ['sku' => 'required|alpha_dash:ascii|max:40', 'name' => 'required|string|max:100', 'kind' => 'required|in:product,service', 'price' => 'required|string', 'cost' => 'nullable|string', 'reorder_at' => 'nullable|integer|min:0|max:100000000'],
            'pricing' => ['item_id' => 'required|integer|min:1', 'price' => 'required|string', 'reorder_at' => 'required|integer|min:0|max:100000000'],
            'supplier' => ['supplier_id' => 'nullable|integer|min:1', 'name' => 'required|string|max:100', 'email' => 'nullable|email|max:255'],
            'receive','cancel' => ['order_id' => 'required|integer|min:1'],
            default => ['number' => 'required|string|alpha_dash:ascii|max:50', 'lines' => 'required|array|max:10', 'lines.*' => 'array:item_id,quantity,price', 'lines.*.item_id' => 'nullable|integer|min:1', 'lines.*.quantity' => 'nullable|integer|min:1|max:9999', 'lines.*.price' => 'nullable|string'] + ($action === 'purchase' ? ['supplier_id' => 'required|integer|min:1'] : ['prices' => 'required|array', 'prices.*' => 'string', 'customer_id' => 'required|integer|min:1', 'due_on' => 'required|date_format:Y-m-d']),
        };
        $invoice = (new Inventory($ledger))->record(['action' => $action] + $request->validate($rules));

        return $invoice ? to_route('invoices.show', $invoice)->with('status', 'Invoice issued and stock updated.') : to_route('inventory')->with('status', 'Inventory updated.');
    }
}
