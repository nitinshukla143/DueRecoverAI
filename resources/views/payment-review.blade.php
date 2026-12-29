@extends('layouts.workspace')
@section('title','Payment review')
@section('workspace')
<div class="d-flex flex-wrap gap-3 align-items-center mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Finance · {{ $workspace->name }}</p><h1>Payment review</h1></div>
    <a class="btn border" href="{{ route('review',request()->boolean('open')?[]:['open'=>1]) }}">{{ request()->boolean('open')?'All receipts':'Open cases' }}</a>
</div>
<p class="text-body-secondary">Review Stripe receipts, refunds and chargebacks. Reversals reduce net receipts without reopening invoices. Open cases hold agency commissions.</p>
@forelse($receipts as $receipt)
    @php
        $rows=$cases->get($receipt->id,collect());
        $held=$rows->contains('open',true);
        $net=$receipt->amount-$rows->whereIn('state',['succeeded','lost'])->sum('amount');
        $money=fn($amount)=>$receipt->currency.' '.App\Services\Regional::money($amount,$receipt->currency);
        $provider=App\Services\RecurringPayments::provider($receipt);
    @endphp
    <article class="panel p-4 mb-3 text-break">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <h2 class="h5 mb-0 me-auto">{{ $receipt->number }}</h2>
            <span class="badge {{ $held?'text-bg-warning':'text-bg-light' }}">{{ $held?'Review required':($provider==='simulation'?'Simulation':'Stripe') }}</span>
            @if($provider==='stripe')
                <form method="post" action="{{ route('review.act',$receipt->id) }}">@csrf<button name="action" value="check" class="btn btn-sm border">Reconcile</button></form>
            @endif
        </div>
        <p class="small text-body-secondary">{{ $receipt->paid_on }} · {{ $receipt->intent ?? 'Demo payment' }}</p>
        <div class="row g-3 mb-3">
            @foreach(['Received'=>$receipt->amount,'Reversed'=>$receipt->amount-$net,'Net receipts'=>$net] as $label=>$value)
                <div class="col-sm-4"><div class="small text-body-secondary">{{ $label }}</div><strong>{{ $money($value) }}</strong></div>
            @endforeach
        </div>
        @foreach($rows as $row)
            <div class="border-top py-3">
                <strong>{{ ucfirst($row->kind) }} · {{ str_replace('_',' ',$row->state) }}</strong> {{ $row->amount?$money($row->amount):'' }}
                <div class="small">{{ $row->reason }} {{ $row->external_id }}</div>
                @if($row->deadline)<div class="text-danger">Evidence due {{ $row->deadline }} UTC</div>@endif
                @if($row->kind==='dispute' && $row->open)<p>Submit evidence or accept the dispute in Stripe. Reconcile here to verify the outcome.</p>@endif
                @if($row->state==='unknown')<p>Verify the request in Stripe before further action. Reference {{ $row->reference }}</p>@endif
                <details class="mt-2 small"><summary>Internal review</summary>
                    <form method="post" action="{{ route('review.act',$receipt->id) }}" class="mt-2">
                        @csrf<input type="hidden" name="case" value="{{ $row->id }}">
                        <label class="d-block">Case note · omit sensitive data<textarea class="form-control mb-2" name="note" maxlength="1000" required>{{ $row->note }}</textarea></label>
                        @if($row->kind==='risk' && $row->open)<label><input type="checkbox" name="clear" value="1"> Mark warning reviewed</label>@endif
                        <button class="btn btn-sm border" name="action" value="note">Save review</button>
                    </form>
                </details>
            </div>
        @endforeach
        @if(!$held && $net>0 && $provider)
            <details class="border-top pt-3"><summary>Full or partial refund</summary>
                <form method="post" action="{{ route('review.act',$receipt->id) }}" class="mt-3 d-flex flex-wrap align-items-end gap-3">
                    @csrf<input type="hidden" name="reference" value="{{ Illuminate\Support\Str::uuid() }}">
                    <label>Amount in {{ $receipt->currency }}<input name="amount" class="form-control" inputmode="decimal" required></label>
                    <label><input type="checkbox" class="form-check-input" name="confirm" value="1" required> I approve this refund</label>
                    <button name="action" value="refund" class="btn btn-outline-danger">{{ $provider==='simulation'?'Simulate refund':'Refund to original payment' }}</button>
                </form>
            </details>
        @elseif(!$provider)<p>Check the workspace mapping and Stripe webhook configuration.</p>@endif
    </article>
@empty
    <section class="panel p-4"><h2 class="h5">{{ request()->boolean('open')?'No open cases':'No eligible receipts yet' }}</h2>Confirmed Stripe checkout and recurring payments appear here.</section>
@endforelse
{{ $receipts->withQueryString()->links('pager') }}
@endsection
