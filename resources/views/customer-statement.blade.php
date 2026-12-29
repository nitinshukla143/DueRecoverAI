<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
body{font:10pt "DejaVu Sans",sans-serif;color:#192542}
h1,h2{color:#4437c6}
table{width:100%;border-collapse:collapse;table-layout:fixed}
th,td{padding:8px 4px;border-bottom:1px solid #dee2ee;overflow-wrap:break-word;text-align:right}
th{background:#eef0ff}
td:first-child,th:first-child{text-align:left;width:24%}
</style></head><body>
@isset($statement)
<h1>Account statement · {{ $statement->customer }}</h1>
<p>{{ $statement->business }} · Snapshot {{ $statement->created_at }} UTC · Confirmed receipts and credits only.</p>
@else
<h1>Saved invoice statement</h1>
<p>{{ auth()->user()->email }} · {{ now('UTC')->toDateTimeString() }} UTC</p>
<p>Includes active saved links only. Credits reduce the balance. Payment promises are excluded.</p>
@endisset
@foreach($rows->groupBy('currency') as $currency=>$items)
    <h2>{{ $currency }}</h2>
    <table>
        <thead><tr><th>Business / invoice</th><th>Issued</th><th>Due</th><th>Total</th><th>Credits</th><th>Paid</th><th>Balance</th></tr></thead>
        <tbody>
        @foreach($items as $item)
            <tr><td>{{ $item->business }}<br>{{ $item->number }}</td><td>{{ $item->issued_on }}</td><td>{{ $item->due_on }}</td>
                @foreach(['total','settlement_credit','paid','balance'] as $key)<td>{{ App\Services\Ledger::format($item->$key,$currency) }}</td>@endforeach
            </tr>
        @endforeach
        <tr><th>{{ $currency }} totals</th><th></th><th></th>
            @foreach(['total','settlement_credit','paid','balance'] as $key)<th>{{ App\Services\Ledger::format($items->sum($key),$currency) }}</th>@endforeach
        </tr>
        </tbody>
    </table>
@endforeach
</body></html>
