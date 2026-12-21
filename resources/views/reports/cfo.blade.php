<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
@page{margin:36px 44px}body{font:10pt "DejaVu Sans",sans-serif;color:#16203d}
h1{font-size:21pt;color:#4437c6;margin:4px 0}h2{font-size:13pt;margin:13px 0 5px}p{margin:4px 0;overflow-wrap:break-word}
table{width:100%;border-collapse:collapse}td,th{text-align:right;padding:4px;border-bottom:1px solid #dfe3f2}td:first-child,th:first-child{text-align:left}
small{color:#46516a}section{page-break-inside:avoid}
</style></head><body>
@php($money=fn($n)=>$n===null?'—':(($n<0?'−':'').App\Services\Ledger::format(abs((int)$n),$data['currency'])))
<small>{{ $data['today'] }} · {{ $data['currency'] }} · Private</small>
<h1>Executive cash report</h1>
<p>{{ $data['name'] }}</p>
<h2>Cash performance · {{ $data['from'] }} to {{ $data['today'] }}</h2>
<table><tr><th>Posted activity</th><th>Last 30 days</th><th>Prior 30 days</th></tr>
@foreach(['sales'=>'Sales received','cost'=>'Expenses','profit'=>'Cash profit','excluded'=>'Other credits excluded'] as $key=>$label)
    <tr><td>{{ $label }}</td><td>{{ $money($data['current'][$key]) }}</td><td>{{ $money($data['previous'][$key]) }}</td></tr>
@endforeach
</table>
<p>Cash margin {{ $data['current']['margin']===null?'—':$data['current']['margin'].'%' }} · Planning score {{ $data['score']??'—' }}</p>
<small>Sales credits less posted debits. Transfers excluded. Results depend on category accuracy.</small>
<section>
<h2>Runway · {{ $data['runway'] }}</h2>
<p>Current cash {{ $money($data['cash']) }} · Weekly net burn {{ $money($data['burn']) }}</p>
<table><tr><th>Week ending</th><th>Inflow</th><th>Outflow</th><th>Closing</th></tr>
@foreach($data['weeks'] as $week)
<tr><td>{{ $week['end'] }}</td><td>{{ $money($week['income']) }}</td><td>{{ $money($week['expense']) }}</td><td>{{ $money($week['balance']) }}</td></tr>
@endforeach
</table>
<small>Weekly estimates may miss shortfalls within a week. Limited history shows commitments only.</small>
</section>
<h2>Review priorities</h2>
@foreach($data['actions'] as $action)<p>• {{ $action }}</p>@endforeach
<h2>Goals</h2>
@forelse($data['goals'] as $goal)
<section><p><strong>{{ $goal['label'] }}</strong> · {{ $goal['status'] }}</p>
<p>{{ App\Services\VirtualCfo::METRICS[$goal['metric']] }} · {{ $money($goal['value']) }} of {{ $money($goal['target']) }} · {{ $goal['start'] }} – {{ $goal['deadline'] }}</p></section>
@empty<p>No active goals.</p>@endforelse
</body></html>
