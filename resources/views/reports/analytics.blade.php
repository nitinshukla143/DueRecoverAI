<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
@page { margin: 36px 42px; }
body { font: 10pt "DejaVu Sans", sans-serif; color: #16203d; }
h1 { color: #4437c6; font-size: 20pt; margin: 0 0 4px; }
h2 { font-size: 13pt; margin: 16px 0 6px; }
p { font-size: 9pt; color: #46516a; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td, th { padding: 5px; text-align: right; border-bottom: 1px solid #dfe3f2; overflow-wrap: break-word; }
th { background: #eeedff; color: #392fa4; }
td:first-child, th:first-child { text-align: left; width: 35%; }
.page { page-break-before: always; }
.customers { font-size: 8pt; }
.customers td:first-child, .customers th:first-child { width: 22%; }
</style>
</head>
<body>
@foreach($tables as $name=>$rows)
    @if(in_array($name,['Summary','Weekly forecast','Customers']))
        <h1 class="{{ $loop->first?'':'page' }}">Receivables · {{ $currency }}</h1>
        <p>{{ $workspace->name }} · {{ $today }} · {{ $workspace->timezone }}</p>
    @endif
    <h2>{{ $name }}</h2>
    @if($name==='Weekly forecast')
        <p>Through {{ $end }}. Confirmed promises take priority. Other estimates use due dates plus median delay when available. Excludes disputed and past expected amounts.</p>
    @elseif($name==='Customers')
        <p>Score = percentage of eligible invoices paid in full on time. Eligible invoices have elapsed due dates and no active dispute. Median delay requires three settled invoices. A dash means insufficient history.</p>
    @endif
    <table class="{{ $name==='Customers'?'customers':'' }}">
        <thead><tr>@foreach($rows[0] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach(array_slice($rows,1) as $row)
            <tr>@foreach($row as $index=>$value)
                <td>{{ App\Services\ReceivablesReport::moneyColumn($name,$index) ? App\Services\Ledger::format($value,$currency) : $value }}</td>
            @endforeach</tr>
        @endforeach
        </tbody>
    </table>
@endforeach
</body>
</html>
