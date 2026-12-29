@extends('layouts.workspace')
@section('title','Accounting')
@section('workspace')
@php($money=fn($value)=>($value<0?'−':'').App\Services\Ledger::format(abs($value),$currency))
<header class="d-flex gap-3 flex-wrap align-items-end mb-4">
    <div class="me-auto"><p class="eyebrow">Finance · {{ $currency }}</p><h1>Accounting</h1></div>
    <form class="d-flex flex-wrap gap-2 align-items-end">
        <label>Year<input type="number" class="form-control" min="1900" max="{{ $current }}" value="{{ $year }}" name="year"></label>
        <label>Currency<select class="form-select" name="currency">@foreach($currencies as $code)<option @selected($code===$currency)>{{ $code }}</option>@endforeach</select></label>
        <button class="btn btn-primary">View books</button>
    </form>
</header>
@if($drift)<div class="alert alert-danger">Earlier records changed after closing. Compare the frozen statement with live sources before relying on these balances.</div>@endif
@if($closed)<div class="alert alert-info">Closed year · Frozen statements and journal</div>@endif
<p>Calendar year {{ $year }} · Amounts in {{ $currency }}. Includes issued invoices, confirmed receipts, catalog costs, received purchases, posted cash plan expenses and journal entries.</p>
<div class="row g-3 mb-4">
    @foreach(['Profit and loss'=>['Revenue'=>'income','Expenses'=>'expense','Net profit'=>'profit'],'Balance sheet'=>['Assets'=>'assets','Liabilities'=>'liabilities','Equity including profit'=>'equity']] as $heading=>$rows)
        <div class="col-lg-6"><section class="panel p-3 h-100">
            <h2 class="h5">{{ $heading }}</h2>
            @foreach($rows as $label=>$key)
                <div class="d-flex justify-content-between border-top py-2 gap-2">{{ $label }} <strong>{{ $money($statement[$key]) }}</strong></div>
            @endforeach
        </section></div>
    @endforeach
</div>
<section class="panel p-3 mb-3">
    <h2 class="h5">GST & VAT activity</h2>
    <p>Output tax from invoices less input tax entered manually. Review adjustments before filing.</p>
    @foreach(['GST','VAT'] as $type)
        @php($output=-$statement['tax'][$type])
        @php($input=$statement['tax']['Input '.$type])
        <p>{{ $type }} · Output {{ $money($output) }} · Input {{ $money($input) }} · <strong>Net {{ $money($output-$input) }}</strong></p>
    @endforeach
</section>
<details class="panel p-3 mb-3">
    <summary class="fw-semibold">Chart of accounts & trial balance</summary>
    <div class="table-responsive"><table class="table"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th></tr></thead>
    <tbody>
    @foreach($statement['balances'] as $account=>$value)
        <tr><td>{{ $account }}</td><td>{{ $money(max(0,$value)) }}</td><td>{{ $money(max(0,-$value)) }}</td></tr>
    @endforeach
    </tbody></table></div>
</details>
@if($locked && !$closed)<p>Posting locked by a later close. Figures use live sources.</p>@endif
@if(!$locked)
<details class="panel p-3 mb-3">
    <summary class="fw-semibold">Post a journal entry</summary>
    <p class="mt-2">Record additional activity once. Reverse mistakes with an opposite entry and a new reference.</p>
    <form class="row g-2 align-items-end" action="{{ route('books.store') }}" method="post">
        @csrf
        <input type="hidden" name="currency" value="{{ $currency }}">
        <label class="col-sm-6">Reference<input required class="form-control" name="reference" maxlength="60"></label>
        <label class="col-sm-6">Date<input required class="form-control" type="date" name="posted_on" min="{{ $year }}-01-01" max="{{ min($today,$year.'-12-31') }}" value="{{ min($today,$year.'-12-31') }}"></label>
        @foreach(['debit','credit'] as $side)
            <label class="col-sm-6">{{ ucfirst($side) }}<select class="form-select" required name="{{ $side }}"><option value="">Select account</option>@foreach($manual as $account)<option>{{ $account }}</option>@endforeach</select></label>
        @endforeach
        <label class="col-sm-6">Amount<input class="form-control" required name="amount" inputmode="decimal"></label>
        <div class="col-sm-6"><button class="btn btn-primary" name="kind" value="journal">Post entry</button></div>
    </form>
</details>
@endif
<section class="panel p-3 mb-3">
    <h2 class="h5">Supplier balances today</h2>
    <p>Live across all years. Record completed payments only. No funds are transferred. Returns immediately remove stock and create supplier credit notes.</p>
    @forelse($orders as $id=>$order)
        <details class="border-top py-2">
            <summary class="text-break">{{ $order['label'] }} · Due {{ $money($order['due']) }}</summary>
            <p>Received {{ $order['date'] }} · {{ $money($order['total']) }}</p>
            @foreach($order['activity'] as $entry)
                <p>{{ $entry->posted_on }} · {{ $entry->reference }} · {{ $entry->kind==='return'?'Credit note × '.$entry->quantity:'Payment' }} · {{ $money($entry->amount) }}</p>
            @endforeach
            @if($order['due']>0)
                @foreach(['payment'=>'Record payment','return'=>'Return stock'] as $kind=>$label)
                    <form class="row g-2 align-items-end mb-3" method="post" action="{{ route('books.store') }}">
                        @csrf
                        <input type="hidden" name="currency" value="{{ $currency }}">
                        <input type="hidden" name="order_id" value="{{ $id }}">
                        <label class="col-sm-4">Reference<input class="form-control" name="reference" required maxlength="60"></label>
                        @if($kind==='return')
                            <input type="hidden" name="posted_on" value="{{ $today }}">
                            <label class="col-sm-4">Product<select class="form-select" name="line_id">@foreach($order['lines'] as $line)<option value="{{ $line->line }}">{{ $line->sku }} · {{ $money($line->unit_price) }}</option>@endforeach</select></label>
                            <label class="col-sm-4">Quantity<input class="form-control" name="quantity" type="number" min="1" required></label>
                        @else
                            <label class="col-sm-4">Payment date<input class="form-control" type="date" name="posted_on" min="{{ $order['date'] }}" max="{{ $today }}" value="{{ $today }}" required></label>
                            <label class="col-sm-4">Amount<input class="form-control" name="amount" inputmode="decimal" required></label>
                        @endif
                        <div class="col-12"><button class="btn border" name="kind" value="{{ $kind }}">{{ $label }}</button></div>
                    </form>
                @endforeach
            @endif
        </details>
    @empty
        <a href="{{ route('inventory') }}">Receive a purchase order in Inventory</a>
    @endforelse
    {{ $orders->withQueryString()->links('pager') }}
</section>
<section class="panel p-3 mb-3">
    <h2 class="h5">Journal · {{ $year }}</h2>
    <div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Reference</th><th>Debit</th><th>Credit</th><th>Amount</th></tr></thead>
        <tbody>
        @forelse($journal as $row)
            <tr>@foreach(['date','reference','debit','credit'] as $key)<td>{{ $row[$key] }}</td>@endforeach<td>{{ $money($row['amount']) }}</td></tr>
        @empty
            <tr><td colspan="5">No postings this year.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $journal->withQueryString()->links('pager') }}
</section>
@if(!$locked && $year<$current)
<form class="panel p-3" action="{{ route('books.store') }}" method="post">
    @csrf
    <input type="hidden" name="currency" value="{{ $currency }}">
    <input type="hidden" name="year" value="{{ $year }}">
    <label><input type="checkbox" name="confirm" value="1" required> Freeze this report and block new accounting entries through {{ $year }} for {{ $currency }}. This cannot be undone here.</label>
    <button class="btn btn-outline-danger mt-2" name="kind" value="close">Close {{ $year }}</button>
</form>
@endif
@endsection
