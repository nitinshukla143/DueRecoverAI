@extends('layouts.workspace')
@section('title','Bank reconciliation')
@section('workspace')
@php
    $money=fn($amount,$code)=>($amount<0?'−':'').App\Services\Regional::money(abs((int)$amount),$code);
@endphp
<div class="d-flex flex-wrap gap-2 align-items-center mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Finance · {{ $workspace->name }}</p><h1>Bank reconciliation</h1></div>
    <a class="btn border" href="{{ route('bank.insights') }}">Cash flow</a>
    <a href="{{ route('feeds') }}" class="btn border">Bank connections</a>
    <a href="{{ route('bank.report',$filters) }}" class="btn border">Export CSV</a>
    <form method="post" action="{{ route('bank.match') }}">@csrf<button class="btn btn-primary">Run matching</button></form>
</div>
@if($selected)
    <section class="panel p-4 mb-4 text-break">
        <h2 class="h5">Review {{ $selected->transaction_id }} · {{ $selected->account }}</h2>
        <p>{{ $selected->description }} · {{ $selected->reference }} · {{ $selected->posted_on }}</p>
        <p>Choose records totaling <strong>{{ $selected->currency }} {{ $money($selected->amount+$selected->fee,$selected->currency) }}</strong> before fees. This links existing records only.</p>
        <form method="post" action="{{ route('bank.resolve',$selected->id) }}">
            @csrf
            <div class="overflow-auto mb-3" style="max-height:18rem">
                @forelse($options as $key=>$option)
                    <label class="d-block py-2 border-top"><input class="form-check-input" type="checkbox" name="sources[]" value="{{ $key }}"> {{ $option->number }} · {{ ucfirst($option->source) }} {{ $option->reference }} · {{ $money($option->amount,$selected->currency) }}</label>
                @empty<p>No eligible records in this currency on or before the posting date.</p>@endforelse
            </div>
            @if($options->isNotEmpty())
                <label class="d-block mb-3"><input type="checkbox" name="confirm" value="1" required> I verified this settlement</label>
                <button class="btn btn-primary" name="action" value="match">Link settlement</button>
            @endif
            <a href="{{ route('bank',$filters) }}" class="btn border">Cancel</a>
        </form>
    </section>
@endif
<details class="panel p-3 mb-3" @if($accounts->isEmpty() || $errors->any()) open @endif>
    <summary class="fw-semibold">Import bank statement</summary>
    <p class="small mt-3">Use a consistent account alias and unique transaction IDs. Enter credits as positive and debits as negative. Amount includes the effect of fees. Use YYYY-MM-DD dates. <a href="{{ route('bank.report',['template'=>1]) }}">Download template</a></p>
    <form enctype="multipart/form-data" action="{{ route('bank.store') }}" method="post" class="row g-3 align-items-end">
        @csrf
        <label class="col-md-4">Account alias<input class="form-control" name="account" maxlength="40" placeholder="Operating" required></label>
        <label class="col-md-5">CSV or XLSX · 500 rows · 2 MB<input class="form-control" name="file" type="file" accept=".xlsx,.csv" required></label>
        <div class="col-md-3"><button class="btn btn-primary w-100">Import &amp; match</button></div>
    </form>
</details>
<form method="get" action="{{ route('bank') }}" class="row g-2 align-items-end mb-4 small">
    <label class="col-sm-6 col-xl-3">Account<select name="account" class="form-select"><option value="">All accounts</option>@foreach($accounts as $account)<option @selected(request('account')===$account)>{{ $account }}</option>@endforeach</select></label>
    <label class="col-sm-6 col-xl-3">Status<select name="state" class="form-select"><option value="">All statuses</option>@foreach(['automatic','manual','pending','held','review'] as $state)<option value="{{ $state }}" @selected(request('state')===$state)>{{ ucfirst($state) }}</option>@endforeach</select></label>
    @foreach(['from','to'] as $name)<label class="col-6 col-xl-2">{{ ucfirst($name) }}<input class="form-control" name="{{ $name }}" type="date" value="{{ request($name) }}"></label>@endforeach
    <div class="col-xl-2"><button class="btn border w-100">Apply</button></div>
</form>
@foreach($totals as $total)
    <section class="panel p-3 mb-3">
        <div class="d-flex justify-content-between mb-3"><strong>{{ $total->currency }} · Cash movement</strong><span class="badge {{ $total->unresolved?'text-bg-warning':'text-bg-success' }}">{{ $total->unresolved }} unresolved</span></div>
        <div class="row g-3">
            @foreach(['Deposits'=>'deposits','Debits'=>'debits','Included fees'=>'fees','Net movement'=>'net','Matched net'=>'settled'] as $label=>$key)
                <div class="col-6 col-md text-break"><div class="small text-body-secondary">{{ $label }}</div><strong>{{ $money($total->$key,$total->currency) }}</strong></div>
            @endforeach
        </div>
    </section>
@endforeach
<section class="panel p-4">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <h2 class="h5 mb-0 me-auto">Settlement history</h2>
        <a class="small" href="{{ route('bank.outstanding') }}">All unlinked ledger records · CSV</a>
    </div>
    @forelse($entries as $entry)
        <article class="border-top py-3 text-break">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <strong class="me-auto">{{ $entry->description ?: $entry->transaction_id }}</strong>
                <strong>{{ $entry->currency }} {{ $money($entry->amount,$entry->currency) }}</strong>
                <span class="badge {{ in_array($entry->state,['automatic','manual'])?'text-bg-success':'text-bg-warning' }}">{{ ucfirst($entry->state) }}</span>
            </div>
            <div class="small text-body-secondary my-2">{{ $entry->posted_on }} · {{ $entry->account }} · {{ $entry->transaction_id }} · {{ $entry->reference ?: 'No reference' }} · Fee {{ $money($entry->fee,$entry->currency) }}</div>
            @if($links->has($entry->id))
                @foreach($links[$entry->id] as $link)<div class="small">{{ ucfirst($link->source) }} · {{ $link->reference }} · {{ $money($link->amount,$entry->currency) }}</div>@endforeach
                @if($entry->state==='review')<p class="text-danger">Linked record changed. Verify before relinking.</p>@endif
                <details class="small mt-2"><summary>Matched {{ $entry->matched_at }} UTC</summary>
                    <form action="{{ route('bank.resolve',$entry->id) }}" method="post">@csrf
                        <label><input type="checkbox" name="confirm" value="1" required> Remove links and hold for manual review</label>
                        <button class="btn btn-sm btn-outline-danger" name="action" value="unlink">Unlink</button>
                    </form>
                </details>
            @else
                <a class="btn btn-sm btn-outline-primary" href="{{ route('bank',['entry'=>$entry->id]+$filters) }}">Review settlement</a>
            @endif
        </article>
    @empty<p class="small text-body-secondary">No transactions here. Import a statement or adjust the filters.</p>@endforelse
    {{ $entries->withQueryString()->links('pager') }}
</section>
@endsection
