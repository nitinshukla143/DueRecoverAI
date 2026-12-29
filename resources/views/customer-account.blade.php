@extends('layouts.app')
@section('title','My invoices')
@section('content')
<header class="d-flex flex-wrap gap-3 align-items-center mb-4">
    <div class="me-auto text-break"><p class="eyebrow">Customer account</p><h1>My invoices</h1>{{ auth()->user()->email }}</div>
    @if(auth()->user()->hasVerifiedEmail())<a class="btn btn-primary" href="{{ route('shared-documents') }}">Shared documents</a>@endif
    <a class="btn border" href="{{ route('security') }}">Account security</a>
    @if(isset($totals) && $totals->isNotEmpty())
        <a class="btn btn-primary" href="{{ route('customer.statement') }}">Statement PDF ↓</a>
    @endif
</header>
@if(!auth()->user()->hasVerifiedEmail())
    <section class="panel p-4">
        <h2 class="h4">Verify your billing email</h2>
        <p>Open the verification email in this browser. Then add the private link supplied by the business.</p>
        @if(config('mail.default')==='smtp')
            <form action="{{ route('security.save') }}" method="post">@csrf
                <input type="hidden" name="customer" value="1">
                <button class="btn btn-primary">Send verification email</button>
            </form>
        @else
            <p>Email verification is unavailable. You can still use your original invoice link.</p>
        @endif
    </section>
@else
    @php($money=fn($amount,$currency)=>$currency.' '.App\Services\Regional::money($amount,$currency))
    <form class="panel p-4 mb-4" action="{{ route('customer.link') }}" method="post">
        @csrf
        <label for="invoice-link" class="fw-semibold mb-2">Add a private invoice link</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="invoice-link" name="invoice_link" type="password" autocomplete="off" class="form-control w-auto flex-grow-1" placeholder="Paste the full invoice URL" required maxlength="2048">
            <button class="btn btn-primary">Add invoice</button>
        </div>
        <small class="text-body-secondary">Use the email on the invoice. Only saved, active links appear here. Replaced, revoked or expired links also disappear from your statement.</small>
    </form>
    @if($totals->isEmpty())
        <div class="panel p-4"><h2 class="h4">No active invoices saved</h2>Ask the business for a private link to each invoice you want to track.</div>
    @else
        <div class="row g-3 mb-4">
            @foreach($totals as $row)
                <div class="col-lg-6"><article class="panel featured p-4">
                    <span>Outstanding · {{ $row->invoices }} saved</span>
                    <div class="fs-2 fw-bold">{{ $money($row->outstanding,$row->currency) }}</div>
                    <span>Confirmed payments · {{ $money($row->received,$row->currency) }}</span>
                </article></div>
            @endforeach
        </div>
        <h2 class="h4">Saved invoices</h2>
        <p>Open an invoice to pay, request installments, dispute a charge or stop reminders from that business.</p>
        @foreach($invoices as $invoice)
            <article class="panel p-3 mb-2 d-flex flex-wrap align-items-center gap-3 text-break">
                <div class="me-auto"><strong>{{ $invoice->business }} · {{ $invoice->number }}</strong>
                    <div class="small">Due {{ $invoice->due_on }} · Access ends {{ $invoice->expires_at }} UTC</div>
                    @if($invoice->dispute)<span class="badge text-bg-warning">Dispute · {{ $invoice->dispute }}</span>@endif
                </div>
                <div><strong>{{ $money($invoice->balance,$invoice->currency) }}</strong><div class="small">{{ $invoice->balance>0?'Remaining':'Settled' }}</div></div>
                <a class="btn btn-outline-primary" href="{{ route('customer.invoice.show',$invoice->id) }}">Open invoice</a>
                <form method="post" action="{{ route('customer.forget',$invoice->id) }}" data-confirm="Remove this saved link from your account?">@csrf @method('DELETE')
                    <button class="btn border">Remove</button>
                </form>
            </article>
        @endforeach
        {{ $invoices->withQueryString()->links('pager') }}
        <h2 class="h4 mt-4">Payment history</h2>
        @forelse($payments as $payment)
            <div class="border-bottom py-3 d-flex align-items-center flex-wrap gap-3">
                <div class="me-auto text-break">{{ $payment->business }} · {{ $payment->number }}<div class="small">{{ $payment->paid_on }}</div></div>
                <strong>{{ $money($payment->amount,$payment->currency) }}</strong>
                <a href="{{ route('customer.invoice.receipt',[$payment->invoice_id,$payment->id]) }}">Receipt #{{ $payment->id }} PDF ↓</a>
            </div>
        @empty
            <p>No confirmed payments for your saved invoices.</p>
        @endforelse
        {{ $payments->withQueryString()->links('pager') }}
    @endif
@endif
@endsection
