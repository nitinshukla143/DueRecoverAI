@extends('layouts.workspace')
@section('title','Payment plans')
@section('workspace')
@php($money=fn($value,$currency)=>$currency.' '.App\Services\Ledger::format($value,$currency))
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <div class="me-auto text-break">
        <p class="eyebrow mb-2">NEGOTIATIONS · {{ $workspace->timezone }}</p>
        <h1>{{ $invoice?'Plan for '.$invoice->number:'Payment plans' }}</h1>
    </div>
    @if($invoice)
        <a class="btn border" href="{{ route('negotiations') }}">All plans</a>
        <a class="btn btn-outline-primary" href="{{ route('invoices.show',$invoice->id) }}">Invoice & portal</a>
    @else
        <a class="btn btn-primary" href="{{ route('invoices') }}">Choose invoice</a>
    @endif
</div>
@if(!$invoice)
    <details class="panel p-3 mb-4" @if($errors->any()) open @endif>
        <summary class="fw-semibold">Settlement rules · Up to {{ $workspace->plan_limit }} payments · {{ $workspace->term_limit }} days · {{ $workspace->discount_limit }}% maximum credit</summary>
        <form method="post" action="{{ route('negotiations.rules') }}" class="row g-3 mt-1">
            @csrf
            <label class="col-md-4">Maximum payments<input type="number" class="form-control" min="1" max="12" required name="plan_limit" value="{{ $workspace->plan_limit }}"></label>
            <label class="col-md-4">Final due within days<input type="number" class="form-control" min="7" max="365" required name="term_limit" value="{{ $workspace->term_limit }}"></label>
            <label class="col-md-4">Maximum discount (%)<input type="number" class="form-control" min="0" max="50" required name="discount_limit" value="{{ $workspace->discount_limit }}"></label>
            <small>Changes apply to new drafts and unaccepted offers. Accepted plans keep their terms.</small>
            <div><button class="btn btn-primary">Save rules</button></div>
        </form>
    </details>
    <nav class="nav nav-pills mb-4">
        @foreach(['all','requested','draft','offered','active','missed','completed'] as $key)
            <a href="{{ route('negotiations',['filter'=>$key]) }}" class="nav-link {{ $filter===$key?'active':'' }}">{{ ucfirst($key) }}</a>
        @endforeach
    </nav>
@else
    @php($change=route('negotiations.change',$invoice->id))
    <section class="panel featured p-4 mb-3 text-break">
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center"><strong>{{ $invoice->customer }}</strong><span>Outstanding · {{ $money($invoice->balance,$invoice->currency) }}</span></div>
        @if($plan)
            <hr>
            <p class="small">Proposal #{{ $plan->id }} · {{ $plan->source }}</p>
            @include('installments')
            @if($plan->state!=='active')
                <p class="small mt-3">Approval publishes these exact terms in the invoice portal. Acceptance applies the credit permanently. No payment is recorded.</p>
                <form method="post" action="{{ $change }}" class="d-flex gap-2 flex-wrap" data-confirm="Confirm your decision on these terms?">
                    @csrf<input type="hidden" name="previous" value="{{ $plan->id }}">
                    @if($plan->state!=='offered')<button class="btn btn-light" name="action" value="approve">Approve offer</button>@endif
                    <button class="btn btn-outline-light" name="action" value="withdraw">Withdraw</button>
                </form>
            @else
                <p class="mb-0 small mt-3">Confirmed receipts cover the earliest payments first. Standard reminders are paused until fully settled.</p>
            @endif
        @endif
    </section>
    @if($invoice->balance && !$invoice->active_plan_id)
        <section class="panel p-4 mb-4">
            <h2 class="h5">{{ $plan?'Revise terms':'Prepare an offer' }}</h2>
            <p class="small">Saving a draft replaces the current proposal, including any offer in the portal. Up to {{ $workspace->plan_limit }} payments over {{ $workspace->term_limit }} days.</p>
            <form method="post" action="{{ $change }}" class="row g-3">
                @csrf<input type="hidden" name="previous" value="{{ $plan?->id??0 }}">
                <label class="col-sm-6">Payments<input class="form-control" name="parts" type="number" required min="1" max="{{ $workspace->plan_limit }}" value="{{ min($plan?->parts??3,$workspace->plan_limit) }}"></label>
                <label class="col-sm-6">Frequency<select class="form-select" name="cadence">
                    @foreach(App\Services\PaymentPlans::CADENCES as $key=>$label)<option value="{{ $key }}" @selected($plan?->cadence===$key)>{{ $label }}</option>@endforeach
                </select></label>
                <label class="col-sm-6">First due<input class="form-control" type="date" name="first_due" min="{{ $today }}" required value="{{ $plan->first_due??now($workspace->timezone)->addWeek()->toDateString() }}"></label>
                <label class="col-sm-6">Discount on balance (%)<input class="form-control" type="number" name="discount" min="0" max="{{ $workspace->discount_limit }}" required value="{{ $plan->discount??0 }}"><small>Owner limit · {{ $workspace->discount_limit }}%</small></label>
                <div><button class="btn btn-primary" name="action" value="propose">Save private draft</button></div>
            </form>
            <form class="mt-4 pt-3 border-top" method="post" action="{{ $change }}" data-confirm="Replace the proposal with a new private suggestion?">
                @csrf<input type="hidden" name="previous" value="{{ $plan?->id??0 }}">
                <p class="small">Suggest a schedule starting in seven days with no discount. {{ (!$workspace->private_ai && config('services.openai.key'))?'Sends timing and payment signals to OpenAI for one plan request.':'Uses local rules while OpenAI is offline.' }}</p>
                <button class="btn btn-outline-primary" name="action" value="suggest">{{ (!$workspace->private_ai && config('services.openai.key'))?'Suggest with AI':'Suggest locally' }}</button>
            </form>
        </section>
    @endif
    <h2 class="h5">Proposal history</h2>
@endif
@forelse($plans as $item)
    @php($missed=$item->state==='active'?App\Services\PaymentPlans::timeline($item,$item->outstanding,$today)->where('status','Missed'):collect())
    <article class="panel p-3 mb-3 text-break">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <a class="me-auto" href="{{ route('negotiations',['invoice'=>$item->invoice_id]) }}">{{ $item->number }} · {{ $item->customer }}</a>
            <strong>{{ $money($item->balance-$item->credit,$item->currency) }}</strong>
            <span class="badge text-bg-secondary">{{ ucfirst($item->state) }}</span>
        </div>
        @if($item->approved_at)<div class="small">Owner approved {{ $item->approved_at }} UTC @if($item->accepted_at) · Accepted {{ $item->accepted_at }} UTC @endif</div>@endif
        <small>#{{ $item->id }} · {{ $item->source }} · {{ $item->parts }} payments · {{ $item->cadence }} from {{ $item->first_due }} · {{ $item->discount }}% credit</small>
        @if($missed->isNotEmpty())<p class="text-danger mt-2 mb-0">{{ $missed->count() }} missed · {{ $money($missed->sum('remaining'),$item->currency) }} past due</p>@endif
    </article>
@empty
    <div class="panel p-4">No matching proposals. Open an invoice and choose Payment plan to get started.</div>
@endforelse
{{ $plans->links('pagination::simple-bootstrap-5') }}
@endsection
