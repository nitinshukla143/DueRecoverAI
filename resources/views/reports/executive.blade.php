<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
@page {margin:36px 44px}
body{font:10pt "DejaVu Sans",sans-serif;color:#16203d}
h1{font-size:21pt;color:#4437c6;margin:4px 0}
h2{font-size:13pt;margin:14px 0 5px}
p{margin:5px 0;overflow-wrap:break-word}
table{width:100%;border-collapse:collapse}
td{padding:4px;border-bottom:1px solid #dfe3f2}
td+td{text-align:right;font-weight:bold}
small{color:#46516a}
section{page-break-inside:avoid}
</style></head>
<body>
<small>{{ $today }} · {{ $workspace->timezone }} · {{ $currency }}</small>
<h1>Executive receivables report</h1>
<p>{{ $workspace->name }}</p>
@if($brief)
<section><h2>AI commentary · Verify before sharing</h2>
<p>{{ $brief['summary'] }}</p><p>{{ $brief['priority'] }}</p></section>
@else
<p>Ledger summary · {{ count($risks) }} risk alerts · {{ $groups['follow']??0 }} invoices eligible for follow-up.</p>
@endif
<section><h2>Portfolio snapshot</h2>
<table>
@foreach($metrics as $label=>$amount)
<tr><td>{{ $label }}</td><td>{{ $currency }} {{ App\Services\Ledger::format($amount,$currency) }}</td></tr>
@endforeach
</table>
<p>Forecast from {{ $today }} through {{ $end }} includes commitments and estimates. Neither counts as a receipt.</p></section>
<section><h2>Risk alerts</h2>
<table>@forelse($risks as $label=>$amount)
<tr><td>{{ $label }}</td><td>{{ $currency }} {{ App\Services\Ledger::format($amount,$currency) }}</td></tr>
@empty<tr><td>No alert thresholds reached.</td></tr>@endforelse</table>
<small>Exposures may overlap. These amounts do not represent confirmed losses.</small></section>
<section><h2>Collection priorities</h2>
<p>{{ $groups['follow']??0 }} eligible · {{ $groups['review']??0 }} require review · {{ $groups['wait']??0 }} on pause</p>
@foreach($steps->take(3) as $step)
<p><strong>{{ $step['number'] }}</strong> · {{ $step['advice'] }}</p>
@endforeach
@if($review->isNotEmpty())<p>Review first · {{ $review->first()['number'] }} · {{ $review->first()['advice'] }}</p>@endif
</section>
</body></html>
