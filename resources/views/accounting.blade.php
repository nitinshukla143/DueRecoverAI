@extends('layouts.workspace')
@section('title','Accounting')
@section('workspace')
<p class="eyebrow">INCOMING SYNC · {{ $workspace->currency }}</p>
<h1>Accounting</h1>
<p>Import sales invoices and confirmed receipts. Accounting records stay unchanged at the source.</p>
<div class="row g-3 my-2">
@foreach($providers as $key=>$name)
    @php($ready=App\Services\AccountingClient::configured($workspace->id,$key))
    <div class="col-md-4">
        <section class="panel p-3 h-100 d-flex flex-column align-items-start">
            <span class="badge {{ $ready?'text-bg-success':'text-bg-secondary' }}">{{ $ready?'Configured':'Setup required' }}</span>
            <h2 class="h5 mt-3">{{ $name }}</h2>
            @if($ready)
                <p class="small">Every 30 minutes with scheduler {{ $key==='quickbooks' && config('accounting.quickbooks.sandbox')?'· Sandbox':'' }}</p>
                <form method="post" class="mt-auto" action="{{ route('accounting.sync',$key) }}" data-confirm="Import the next invoice page and post verified allocations?">
                    @csrf<button class="btn btn-primary">Sync next page</button>
                </form>
            @else
                <small>Server authorization required. Ask your administrator to bind this company.</small>
            @endif
        </section>
    </div>
@endforeach
</div>
<section class="panel p-4 my-4">
    <h2 class="h4">TallyPrime XML</h2>
    <p>Export Sales and Receipt vouchers together. Each sale needs a unique New Ref and a matching customer name. Include all Agst Ref receipts for those sales.</p>
    <form method="post" enctype="multipart/form-data" action="{{ route('accounting.sync','tally') }}" class="row g-3">
        @csrf
        <label class="col-md-8">UTF-8 XML · 2 MB maximum<input class="form-control" type="file" name="file" accept=".xml" required></label>
        <label class="col-md-4">Days until due<input class="form-control" type="number" min="0" max="365" name="terms" value="30" required></label>
        <label><input type="checkbox" name="confirm" value="1" required> I verified this company, the {{ $workspace->currency }} amounts and the payment terms. Import matching invoices and post their receipts.</label>
        <div><button class="btn btn-primary">Import vouchers</button></div>
    </form>
</section>
<h2 class="h4">Run history</h2>
<p class="small">Each invoice is processed separately. Check discrepancies in your accounting system before retrying. Manual and online receipts require review.</p>
@forelse($history as $run)
    @php($issues=json_decode($run->issues,true))
    <section class="panel p-3 mb-3 text-break">
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <strong>{{ $providers[$run->provider]??'TallyPrime' }} · Page {{ $run->page }}</strong>
            <span class="badge {{ $issues?'text-bg-warning':'text-bg-success' }}">{{ $issues?'Review required':'Complete' }}</span>
            <small class="ms-auto">{{ $run->created_at }} UTC</small>
        </div>
        <div class="mt-2">{{ $run->checked }} checked · {{ $run->invoices }} new {{ Str::plural('invoice',$run->invoices) }} · {{ $run->receipts }} new {{ Str::plural('receipt',$run->receipts) }}</div>
        @if($issues)
            <details class="mt-2"><summary>Review exceptions</summary>
                @foreach($issues as $issue)<div>{{ $issue }}</div>@endforeach
            </details>
        @endif
    </section>
@empty
    <p class="panel p-3">No accounting runs yet.</p>
@endforelse
{{ $history->links('pagination::simple-bootstrap-5') }}
@endsection
