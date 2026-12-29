@if(!empty($invoice->items) && $invoice->items->isNotEmpty())
<table class="table">
    <thead><tr><th>Item</th><th>Quantity</th><th>Unit price</th><th>Total ({{ $invoice->currency }})</th></tr></thead>
    <tbody>
    @foreach($invoice->items as $line)
        <tr><td class="text-break">{{ $line->sku }} · {{ $line->name }}</td><td>{{ $line->quantity }}</td><td>{{ App\Services\Ledger::format($line->unit_price,$invoice->currency) }}</td><td>{{ App\Services\Ledger::format($line->quantity*$line->unit_price,$invoice->currency) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
