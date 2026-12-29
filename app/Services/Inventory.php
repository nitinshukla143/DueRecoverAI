<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Inventory
{
    public function __construct(private Ledger $ledger) {}

    public function scoped(string $table = 'inventory_items'): Builder
    {
        return DB::table($table)->where('workspace_id', $this->ledger->workspace->id);
    }

    public function low(): Builder
    {
        return $this->scoped()->where('kind', 'product')->whereColumn('stock', '<=', 'reorder_at');
    }

    public static function invoiceLines(int $invoice): Collection
    {
        return DB::table('inventory_lines as l')->join('inventory_items as i', 'i.id', '=', 'l.item_id')->where('l.invoice_id', $invoice)->orderBy('l.id')->get(['i.name', 'i.sku', 'l.quantity', 'l.unit_price']);
    }

    private function money(string $value): int
    {
        $amount = Ledger::minor($value, $this->ledger->workspace->currency);
        if ($amount > 9999999999) {
            throw ValidationException::withMessages(['price' => 'Unit price exceeds 9,999,999,999 minor units.']);
        }

        return $amount;
    }

    public function record(array $data): ?int
    {
        return DB::transaction(function () use ($data): ?int {
            $workspace = $this->ledger->workspace;
            Subscriptions::lock($workspace->id);
            $action = $data['action'];
            if ($action === 'pricing') {
                $item = $this->scoped()->where('currency', $workspace->currency)->lockForUpdate()->find($data['item_id']);
                abort_unless($item, 404);
                $this->scoped()->where('id', $item->id)->update(['price' => $this->money($data['price']), 'reorder_at' => $data['reorder_at']]);
            } elseif ($action === 'supplier' && isset($data['supplier_id'])) {
                $supplier = $this->scoped('inventory_suppliers')->where('id', $data['supplier_id']);
                abort_unless($supplier->exists(), 404);
                $supplier->update(['name' => $data['name'], 'email' => $data['email'] ?? null]);
            } elseif ($action === 'supplier') {
                $this->scoped('inventory_suppliers')->insert(['workspace_id' => $workspace->id, 'name' => $data['name'], 'email' => $data['email'] ?? null]);
            } elseif ($action === 'item') {
                $sku = strtoupper($data['sku']);
                if ($this->scoped()->where('sku', $sku)->exists()) {
                    throw ValidationException::withMessages(['sku' => 'SKU already exists.']);
                }
                $this->scoped()->insert(['workspace_id' => $workspace->id, 'currency' => $workspace->currency, 'sku' => $sku, 'kind' => $data['kind'], 'name' => $data['name'], 'price' => $this->money($data['price']), 'service_cost' => $data['kind'] === 'service' && ! empty($data['cost']) ? $this->money($data['cost']) : 0, 'reorder_at' => $data['reorder_at'] ?? 0]);
            } elseif (in_array($action, ['receive', 'cancel'], true)) {
                $this->closeOrder($data['order_id'], $action === 'receive');
            } else {
                return $this->issue($data, $action === 'purchase');
            }

            return null;
        });
    }

    private function closeOrder(int $id, bool $receive): void
    {
        $orders = $this->scoped('purchase_orders');
        $order = (clone $orders)->lockForUpdate()->find($id);
        abort_unless($order, 404);
        if ($order->status !== 'ordered') {
            throw ValidationException::withMessages(['order' => 'This order is already closed.']);
        }
        if ($receive) {
            foreach (DB::table('inventory_lines')->where('order_id', $id)->get() as $line) {
                $item = $this->scoped()->lockForUpdate()->find($line->item_id);
                abort_unless($item && $item->kind === 'product', 404);
                if ($item->stock + $line->quantity > 100000000) {
                    throw ValidationException::withMessages(['stock' => 'Maximum stock is 100 million per item.']);
                }
                $this->scoped()->where('id', $item->id)->update(['stock' => $item->stock + $line->quantity, 'stock_value' => $item->stock_value + $line->cost]);
            }
        }
        $orders->where('id', $id)->update(['status' => $receive ? 'received' : 'cancelled', 'updated_at' => now()]);
    }

    public static function allocatedCost(int $value, int $stock, int $quantity): int
    {
        return intdiv($value, $stock) * $quantity + intdiv(($value % $stock) * $quantity + intdiv($stock, 2), $stock);
    }

    private function issue(array $data, bool $purchase): ?int
    {
        $lines = [];
        $total = 0;
        $currency = $this->ledger->workspace->currency;
        foreach ($data['lines'] as $row) {
            if (empty($row['item_id']) && empty($row['quantity']) && empty($row['price'])) {
                continue;
            }
            Validator::make($row, ['item_id' => 'required|integer', 'quantity' => 'required|integer|min:1|max:9999', 'price' => $purchase ? 'required|string' : 'prohibited'])->validate();
            $item = $this->scoped()->where('currency', $currency)->lockForUpdate()->find($row['item_id']);
            abort_unless($item, 404);
            if (isset($lines[$item->id]) || ($purchase && $item->kind !== 'product')) {
                throw ValidationException::withMessages(['lines' => 'Select each item once. Only products can be purchased.']);
            }
            $quantity = (int) $row['quantity'];
            $price = $purchase ? $this->money($row['price']) : $item->price;
            if (! $purchase && $this->money($data['prices'][$item->id] ?? '') !== $price) {
                throw ValidationException::withMessages(['price' => 'The catalog price changed. Review current prices before issuing.']);
            }
            $total += $quantity * $price;
            $cost = $quantity * ($purchase ? $price : $item->service_cost);
            if (! $purchase && $item->kind === 'product') {
                if ($item->stock < $quantity) {
                    throw ValidationException::withMessages(['stock' => "Insufficient stock for {$item->sku}."]);
                }
                $value = $item->stock_value;
                $stock = $item->stock;
                $cost = self::allocatedCost($value, $stock, $quantity);
                $this->scoped()->where('id', $item->id)->update(['stock' => $stock - $quantity, 'stock_value' => $value - $cost]);
            }
            $lines[$item->id] = ['item_id' => $item->id, 'quantity' => $quantity, 'unit_price' => $price, 'cost' => $cost];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }
        if ($purchase) {
            abort_unless($this->scoped('inventory_suppliers')->find($data['supplier_id']), 404);
            if ($this->scoped('purchase_orders')->where('reference', $data['number'])->exists()) {
                throw ValidationException::withMessages(['number' => 'Purchase reference already used.']);
            }
            $id = DB::table('purchase_orders')->insertGetId(['workspace_id' => $this->ledger->workspace->id, 'supplier_id' => $data['supplier_id'], 'reference' => $data['number'], 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $id = $this->ledger->saveInvoice(['customer_id' => $data['customer_id'], 'number' => $data['number'], 'description' => 'Products and services', 'issued_on' => $this->ledger->today, 'due_on' => $data['due_on'], 'currency' => $currency, 'amount' => Ledger::format($total, $currency, false)]);
        }
        foreach ($lines as $line) {
            DB::table('inventory_lines')->insert($line + [($purchase ? 'order_id' : 'invoice_id') => $id]);
        }

        return $purchase ? null : $id;
    }
}
