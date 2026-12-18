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
<h1>Invoice {{ $invoice->number }}</h1>
<table><tr><td>Bill to<br><strong>{{ $invoice->customer }}</strong><br>{{ $invoice->email }}</td>
<td class="right">Issued {{ $invoice->issued_on }}<br>Due {{ $invoice->due_on }}</td></tr></table>
<p>{{ $invoice->description }}</p>
<table>
<tr><td>Invoice total</td><td class="right">{{ $money($invoice->total) }}</td></tr>
<tr><td>Received</td><td class="right">{{ $money($invoice->paid) }}</td></tr>
<tr class="total"><td>Balance due</td><td class="right">{{ $money($invoice->balance) }}</td></tr>
</table>
@if($payments->isNotEmpty())
<h2>Payment history</h2>
<table><thead><tr><th>Date</th><th>Reference</th><th class="right">Amount</th></tr></thead>
<tbody>
@foreach($payments as $payment)
<tr><td>{{ $payment->paid_on }}</td><td>{{ $payment->reference }}</td><td class="right">{{ $money($payment->amount) }}</td></tr>
@endforeach
</tbody></table>
@endif
</body>
</html>
