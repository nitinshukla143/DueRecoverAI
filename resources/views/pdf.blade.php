<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
@page { margin: 50px; }
body { font: 11pt "DejaVu Sans", sans-serif; color: #192542; }
h1 { font-size: 24pt; color: #4437c6; }
h2 { font-size: 13pt; }
p, td, h1, h2 { overflow-wrap: break-word; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td, th { padding: 12px 6px; border-bottom: 1px solid #dee2ee; text-align: left; }
th { background: #eef0ff; }
.right { text-align: right; }
.total { color: #4437c6; font-weight: bold; background: #eef0ff; }
</style>
</head>
<body>
@php($money = fn($value) => $invoice->currency.' '.App\Services\Ledger::format($value,$invoice->currency))
<h2>{{ $workspace->name }}</h2>
@if(app()->environment('demo'))<p>Demonstration only. All payments are fictional.</p>@endif
@isset($receipt)
<h1>Payment receipt #{{ $receipt->id }}</h1>
<p>Invoice {{ $invoice->number }} · {{ $invoice->customer }}</p>
<table>
<tr><td>Payment date</td><td class="right">{{ $receipt->paid_on }}</td></tr>
<tr class="total"><td>Amount received</td><td class="right">{{ $money($receipt->amount) }}</td></tr>
</table>
@else
<h1>Invoice {{ $invoice->number }}</h1>
<table><tr><td>Bill to<br><strong>{{ $invoice->customer }}</strong>@isset($invoice->email)<br>{{ $invoice->email }}@endisset</td>
<td class="right">Issued {{ $invoice->issued_on }}<br>Due {{ $invoice->due_on }}</td></tr></table>
<p>{{ $invoice->description }}</p>
@include('inventory-lines')
@if($invoice->early_discount ?? 0)<p>Early payment credit · {{ $money($invoice->early_discount) }} for exact discounted settlement by {{ $invoice->discount_until }} without an open plan.</p>@endif
@if($invoice->late_fee ?? 0)<p>One-time late fee · {{ $money($invoice->late_fee) }} from {{ $invoice->fee_on }} if unpaid.</p>@endif
<table>
@if($invoice->tax_type!=='none')
<tr><td>Net amount</td><td class="right">{{ $money($invoice->total-$invoice->tax_amount) }}</td></tr>
<tr><td>{{ $invoice->tax_type }} {{ $invoice->tax_basis/100 }}% @if($invoice->tax_id) · {{ $invoice->tax_id }} @endif</td><td class="right">{{ $money($invoice->tax_amount) }}</td></tr>
@endif
<tr><td>Invoice total</td><td class="right">{{ $money($invoice->total) }}</td></tr>
@if($invoice->settlement_credit)<tr><td>Settlement credit</td><td class="right">{{ $money($invoice->settlement_credit) }}</td></tr>@endif
<tr><td>Received</td><td class="right">{{ $money($invoice->paid) }}</td></tr>
<tr class="total"><td>Balance due</td><td class="right">{{ $money($invoice->balance) }}</td></tr>
</table>
@if($payments->isNotEmpty())
<h2>Payment history</h2>
<table><thead><tr><th>Date</th>@unless(isset($token))<th>Reference</th>@endunless<th class="right">Amount</th></tr></thead>
<tbody>
@foreach($payments as $payment)
<tr><td>{{ $payment->paid_on }}</td>@unless(isset($token))<td>{{ $payment->reference }}</td>@endunless<td class="right">{{ $money($payment->amount) }}</td></tr>
@endforeach
</tbody></table>
@endif
@endisset
</body>
</html>
