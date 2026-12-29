@extends('layouts.workspace')
@section('title','Cash flow')
@section('workspace')
@php
    $money=fn($value,$code)=>($value<0?'−':'').App\Services\Regional::money(abs((int)$value),$code);
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">{{ $workspace->name }} · Last 30 days</p><h1>Cash flow</h1></div>
    <a class="btn border" href="{{ route('cash.plan') }}">Cash plan</a>
    <a href="{{ route('feeds') }}" class="btn border">Bank connections</a>
    <a href="{{ route('bank') }}" class="btn btn-primary">Reconciliation</a>
</div>
<p class="small text-body-secondary">Posted movements from {{ $start }} including unmatched entries and transfers. Compare with the preceding 30 days in the same currency.</p>
@forelse($summary as $item)
    @php
        $net=$item->inflow+$item->outflow;
        $change=$net-$item->previous;
        $code=$item->currency;
    @endphp
    <section class="panel p-4 mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2 mb-3"><h2 class="h5 mb-0 me-auto">{{ $code }} · Net movement</h2>
            <span class="badge {{ $change<0?'text-bg-warning':'text-bg-light' }}">{{ $change>0?'+':'' }}{{ $money($change,$code) }} vs prior period</span>
        </div>
        <div class="row g-3 mb-3">
            @foreach(['Inflow'=>$item->inflow,'Outflow'=>$item->outflow,'Net'=>$net] as $label=>$value)
                <div class="col-sm-4 text-break"><div class="small text-body-secondary">{{ $label }}</div><strong class="fs-4">{{ $money($value,$code) }}</strong></div>
            @endforeach
        </div>
        @foreach($spending->get($code,collect()) as $group)
            <div class="d-flex gap-2 small mt-2"><span class="me-auto">{{ $group->label }}</span><strong>{{ $money(abs($group->spent),$code) }}</strong></div>
            <div class="progress mt-1" role="progressbar" aria-label="{{ $group->label }} share of outflow" aria-valuenow="{{ round(100*$group->spent/$item->outflow) }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:{{ 100*$group->spent/$item->outflow }}%"></div></div>
        @endforeach
    </section>
@empty
    <p class="panel p-4">No activity in the last 60 days. Import a statement or connect a bank.</p>
@endforelse
<section class="panel p-4">
    <h2 class="h5">Transaction categories · All dates</h2>
    <p class="small text-body-secondary">Local AI suggests categories from descriptions and your corrections. Refresh to apply new examples to unconfirmed records. Review uncertain items under Other.</p>
    <div class="d-flex gap-2 flex-wrap mb-3">
        <form method="post" action="{{ route('bank.classify') }}">@csrf<button class="btn btn-sm border">Refresh suggestions</button></form>
        <a href="{{ route('bank.insights',request()->boolean('review')?[]:['review'=>1]) }}" class="btn btn-sm border">{{ request()->boolean('review')?'Show all':'Review Other' }}</a>
    </div>
    @foreach($rows as $row)
        <div class="py-3 border-top text-break">
            <div class="d-flex flex-wrap gap-2"><strong class="me-auto">{{ $row->description ?: $row->reference ?: $row->transaction_id }}</strong><strong>{{ $row->currency }} {{ $money($row->amount,$row->currency) }}</strong></div>
            <p class="small text-body-secondary mb-2">{{ $row->posted_on }} · {{ $row->account }} · {{ $row->classified_by==='owner'?'Confirmed':($row->classified_by?'Suggested':'Unclassified') }}</p>
            <form method="post" action="{{ route('bank.category',$row->id) }}" class="d-flex gap-2">
                @csrf<select class="form-select form-select-sm w-auto" aria-label="Category for {{ $row->transaction_id }}" name="category">
                    @foreach($categories as $category)<option @selected(($row->category??'Other')===$category)>{{ $category }}</option>@endforeach
                </select>
                <button class="btn btn-sm btn-outline-primary">Confirm</button>
            </form>
        </div>
    @endforeach
    {{ $rows->withQueryString()->links('pager') }}
</section>
@endsection
