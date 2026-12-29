<?php

namespace App\Http\Controllers;

use App\Services\Inventory;
use App\Services\Ledger;
use App\Services\ListPages;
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
        $items = $inventory->scoped()->orderBy('name')->get();
        $customers = $ledger->customers()->orderBy('name')->get(['id', 'name']);
        $suppliers = $inventory->scoped('inventory_suppliers')->orderBy('name')->get()->keyBy('id');
        $orders = $inventory->scoped('purchase_orders')->latest('id')->paginate(15);
        $lines = DB::table('inventory_lines')->whereIn('order_id', $orders->pluck('id'))->get()->groupBy('order_id');
        $sales = DB::table('inventory_lines')->whereIn('invoice_id', $ledger->invoices()->select('id'))->selectRaw('item_id, sum(quantity) as units, sum(quantity * unit_price) as billed, sum(cost) as costs')->groupBy('item_id')->get()->keyBy('item_id');

        $catalogRows = ListPages::slice($items, 'catalog_page');
        $supplierRows = ListPages::slice($suppliers, 'supplier_page');

        return view('inventory', compact('catalogRows', 'supplierRows', 'history', 'workspace', 'today', 'items', 'customers', 'suppliers', 'orders', 'lines', 'sales'));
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
