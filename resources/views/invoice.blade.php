@extends('layouts.workspace')
@section('title', 'Invoice '.$invoice->number)
@section('workspace')
@php($money = fn($value) => $invoice->currency.' '.App\Services\Regional::money($value,$invoice->currency))
<a class="small d-inline-block mb-3" href="{{ route('invoices') }}">← {{ __('Invoices') }}</a>
<div class="d-flex align-items-center flex-wrap gap-2 mb-4">
    <h1 class="me-auto text-break">{{ $invoice->number }}</h1>
    <details class="action-menu">
        <summary class="btn border">More actions ⌄</summary>
        <div class="panel">
    <a  href="{{ route('voice',['invoice'=>$invoice->id]) }}">{{ __('Voice agent') }}</a>
    <a  href="{{ route('negotiations',['invoice'=>$invoice->id]) }}">Payment plan</a>
    <a  href="{{ route('team.board',[$workspace->id,'invoice'=>$invoice->id]) }}">Team case</a>
    <a  href="{{ route('documents',['invoice'=>$invoice->id]) }}">Attachments</a>
    <a  href="{{ route('inbox',['invoice'=>$invoice->id]) }}">Conversation</a>
    <a  href="{{ route('recovery.invoice',$invoice->id) }}">Recovery assistant</a>
    @if($linked)<a href="{{ route('accounting') }}">Accounting linked</a>@endif
        </div>
    </details>
    @if($invoice->items->isEmpty() && !$invoice->template_id && !$invoice->fee_for && !$linked && !$invoice->paid && !$hasRecovery && !$checkouts->total())<a href="{{ route('invoices.edit',$invoice->id) }}">{{ __('Edit') }}</a>@endif
    <a class="btn btn-primary" href="{{ route('invoices.pdf',$invoice->id) }}">{{ __('Download PDF') }} ↓</a>
</div>
<section class="panel p-4 mb-4 text-break">
    <div class="d-flex justify-content-between flex-wrap gap-2">
        <div><h2 class="h5">{{ $invoice->customer }}</h2>{{ $invoice->email }}</div>
        <div>{{ __('Issued') }} {{ App\Services\Regional::date($invoice->issued_on) }}<br>{{ __('Due') }} {{ App\Services\Regional::date($invoice->due_on) }}</div>
    </div>
    <p>{{ $invoice->description }}</p>
@include('inventory-lines')
@if($invoice->early_discount ?? 0)<p>Early payment credit · {{ $money($invoice->early_discount) }} for exact discounted settlement by {{ $invoice->discount_until }} without an open plan.</p>@endif
@if($invoice->late_fee ?? 0)<p>One-time late fee · {{ $money($invoice->late_fee) }} from {{ $invoice->fee_on }} if unpaid.</p>@endif
    @include('tax-summary')
    <div class="row gy-3">
        @foreach(['Invoice total'=>$invoice->total,'Received'=>$invoice->paid,'Balance due'=>$invoice->balance] as $label=>$value)
            <div class="col-sm-4"><small class="text-body-secondary">{{ __($label) }}</small><div class="fs-5 fw-bold">{{ $money($value) }}</div></div>
        @endforeach
    </div>
    @if($invoice->settlement_credit)<p>Settlement credit · {{ $money($invoice->settlement_credit) }}</p>@endif
    <div class="mt-3">
        @if($invoice->balance && $invoice->due_on < $today)<span class="badge text-bg-danger">{{ __('Overdue') }}</span>@endif
        <span class="badge {{ $invoice->balance ? 'text-bg-light' : 'text-bg-success' }}">{{ !$invoice->balance ? 'Paid' : ($invoice->paid ? 'Partially paid' : 'Unpaid') }}</span>
    </div>
</section>
@if($invoice->balance)
<form method="post" action="{{ route('payments.store',$invoice->id) }}" class="panel row g-3 mx-0 p-3 pb-4 mb-4">
    @csrf
    <h2 class="h5">Record a verified payment</h2>
    <label class="col-md-4">Amount ({{ $invoice->currency }})<input class="form-control" name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
    <label class="col-md-4">Payment date<input class="form-control" name="paid_on" type="date" required min="{{ $invoice->issued_on }}" max="{{ $today }}" value="{{ old('paid_on',$today) }}"></label>
    <label class="col-md-4">Receipt reference<input class="form-control" name="reference" maxlength="80" value="{{ old('reference') }}" required></label>
    <div class="small text-body-secondary">Only record money received. Saving a receipt locks the invoice and cannot be undone here.</div>
    <div><button class="btn btn-primary">Record payment</button></div>
</form>
@endif
<section class="panel p-4 mb-4">
    <h2 class="h5">Customer payment portal</h2>
    <p class="text-body-secondary">Anyone with this link can view this invoice and its receipts, request installments and accept or decline an approved offer. For service invoices the link also controls future automatic payment permission. Share it privately. Creating a new link replaces the previous one.</p>
    @if($expires)
        <p>Active until {{ $expires }} UTC. Editing this invoice revokes the link.</p>
        @if(session('portal_link_'.$invoice->id))
            <label class="w-100 mb-3">Copy this link now. It appears only once.
                <input readonly class="form-control" value="{{ session('portal_link_'.$invoice->id) }}" id="portal-link">
            </label>
            <div class="d-flex gap-2 mb-3">
                <button type="button" class="btn btn-primary" id="copy-portal">Copy link</button>
                <a class="btn border" href="{{ session('portal_link_'.$invoice->id) }}" target="_blank" rel="noreferrer">Preview invoice ↗</a>
            </div>
        @endif
    @endif
    <div class="d-flex gap-2 flex-wrap">
        <form method="post" action="{{ route('portal.issue',$invoice->id) }}" @if($expires) data-confirm="Replace the current customer link?" @endif>
            @csrf<button class="btn btn-outline-primary">{{ $expires ? 'Replace link' : 'Create 14-day link' }}</button>
        </form>
        @if($expires)
            <form method="post" action="{{ route('portal.revoke',$invoice->id) }}">
                @csrf @method('DELETE')<button class="btn border">Revoke link</button>
            </form>
        @endif
    </div>
    @if($checkouts->total())
        <h3 class="h6 mt-4">Online payments</h3>
        <p class="small">Check the provider before recording a manual payment. Revoking the link leaves existing checkouts and recurring mandates in place. Manage mandates in Agency revenue.</p>
        @foreach($checkouts as $order)
            <div class="py-2 border-top text-break">
                <strong>{{ ucfirst($order->provider) }} · {{ $money($order->amount) }}</strong>
                @if($order->status === 'review')
                    <div class="text-danger">Review required. The provider confirmed payment but it could not be applied. Check the provider and existing receipts before resolving.</div>
                @elseif(in_array($order->status,['opening','unknown','pending']) && now()->gt($order->expires_at))
                    · Checkout window ended. Verify provider status.
                @else
                    · {{ ucfirst($order->status) }}
                @endif
                <div class="small text-body-secondary">{{ $order->created_at }} UTC · {{ $order->provider === 'simulation' ? 'Demo-' : 'Online-' }}{{ $order->reference }} {{ $order->payment_id }}</div>
            </div>
        @endforeach
    {{ $checkouts->withQueryString()->links('pager') }}
    @endif
</section>
<section class="panel p-4">
    <h2 class="h5">Payment history</h2>
    @forelse($payments as $payment)
        <div class="border-top py-3 d-flex gap-3 flex-wrap">
            <span>{{ $payment->paid_on }}</span>
            <span class="me-auto text-break">{{ $payment->reference }}</span>
            <strong>{{ $money($payment->amount) }}</strong>
        </div>
    @empty
        <p>No payments recorded.</p>
    @endforelse
    {{ $payments->withQueryString()->links('pager') }}
</section>
@endsection
