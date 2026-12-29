@extends('layouts.app')
@section('title', 'Invoice '.$invoice->number)
@section('content')
@php($prefix=request()->routeIs('customer.invoice.*')?'customer.invoice.':'portal.')
@if($prefix==='customer.invoice.')
    <a class="d-inline-block mb-3" href="{{ route('customer.index') }}">← My invoices</a>
@else
    <div class="small mb-3"><a href="{{ route('customer.index') }}">My invoices</a> · Save this invoice by copying its private link into your verified account.</div>
@endif
@php($money = fn($value) => $invoice->currency.' '.App\Services\Regional::money($value,$invoice->currency))
<div class="portal mx-auto text-break">
    @if($workspace->brand_email)<a class="d-block mb-3" href="mailto:{{ $workspace->brand_email }}">{{ $workspace->brand_email }}</a>@endif
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-4">
        <div>
            <p class="eyebrow mb-2">{{ $workspace->name }}</p>
            <h1 class="mb-0">{{ __('Invoice') }} {{ $invoice->number }}</h1>
        </div>
        <a class="btn btn-outline-primary" href="{{ route($prefix.'pdf',$token) }}">{{ __('Download PDF') }} ↓</a>
    </div>
    @if($agreement && ($autopay || $mandate))
        <section class="panel p-4 mb-3">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <h2 class="h5 me-auto mb-0">Automatic payments</h2>
                <span class="badge text-bg-light">{{ ucfirst($mandate?->state??'Optional') }}</span>
            </div>
            <p>{{ $agreement->currency }} {{ App\Services\Regional::money($agreement->fee,$agreement->currency) }} monthly for new service invoices only. Billing day {{ $agreement->billing_day }} or the last day of shorter months. Charge on the due date, {{ $agreement->terms }} days after issue, in {{ $workspace->timezone }}.</p>
            <form method="post" action="{{ route($prefix.'mandate',$token) }}">
                @csrf
                @if($mandate)
                    <label class="d-block mb-2"><input type="checkbox" required name="confirm" value="1"> Stop future automatic payments for this agreement. Submitted charges may still settle.</label>
                    <button class="btn btn-outline-danger" name="action" value="stop">Revoke permission</button>
                @else
                    <input type="hidden" name="amount" value="{{ $agreement->fee }}">
                    <input type="hidden" name="currency" value="{{ $agreement->currency }}">
                    <input type="hidden" name="day" value="{{ $agreement->billing_day }}">
                    <input type="hidden" name="terms" value="{{ $agreement->terms }}">
                    <p class="small">For insufficient funds, we may retry after 24 hours and again 72 hours later. Cancel through a current invoice link or contact the business. This invoice remains separate.</p>
                    <label class="d-block mb-3"><input type="checkbox" required name="confirm" value="1"> {{ $autopay==='simulation'?'I agree to simulate recurring payments. No funds will move.':'I authorize this business to save my card with Stripe and collect these recurring charges until I revoke permission.' }}</label>
                    <button class="btn btn-primary" name="action" value="enroll">{{ $autopay==='simulation'?'Simulate mandate':'Set up with Stripe' }}</button>
                @endif
            </form>
        </section>
    @endif
    <section class="panel featured p-4 mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><div>{{ __($invoice->balance ? 'Balance due' : 'Paid in full') }}</div><strong class="fs-2 amount">{{ $money($invoice->balance) }}</strong></div>
            <div>{{ __('Due') }} {{ App\Services\Regional::date($invoice->due_on) }}</div>
        </div>
        @if($invoice->settlement_credit)<div>Settlement credit · {{ $money($invoice->settlement_credit) }}</div>@endif
        <progress class="w-100 mt-3" aria-label="Amount received" max="{{ $invoice->total-$invoice->settlement_credit }}" value="{{ $invoice->paid }}"></progress>
        <small>{{ $money($invoice->paid) }} received of {{ $money($invoice->total) }}</small>
    </section>
    <section class="panel p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <strong>{{ $invoice->customer }}</strong><span class="text-body-secondary">{{ __('Issued') }} {{ App\Services\Regional::date($invoice->issued_on) }}</span>
        </div>
        <p class="mb-0 mt-2">{{ $invoice->description }}</p>
@include('inventory-lines')
        @include('tax-summary')
        @foreach($payments as $payment)
            <div class="d-flex flex-wrap gap-2 justify-content-between border-top pt-2 mt-3">
                <span>{{ __('Received') }} {{ $payment->paid_on }}</span><strong class="text-success">{{ $money($payment->amount) }}</strong>
                <a href="{{ route($prefix.'receipt',[$token,$payment->id]) }}" aria-label="Download receipt {{ $payment->id }}">Receipt PDF ↓</a>
            </div>
        @endforeach
        {{ $payments->withQueryString()->links('pager') }}
    </section>
    @if($discount)
        <p class="alert alert-success">Pay exactly {{ $money($invoice->balance-$discount) }} by {{ $invoice->discount_until }} to earn a {{ $money($discount) }} early payment credit. Payment must be confirmed by the deadline.</p>
    @endif
    @if($invoice->late_fee && $invoice->balance)
        <p class="small">A separate one-time late fee of {{ $money($invoice->late_fee) }} may apply from {{ $invoice->fee_on }}.</p>
    @endif
    @if($invoice->balance)
        @unless($privateDraft) @include('portal-plan') @endunless
        <section class="panel p-4 mb-3">
            <h2 class="h5">Make a payment</h2>
            @if($collecting)
                <p>Automatic payment is being verified. Refresh later before attempting another payment.</p>
            @elseif(!$providers)
                <p class="mb-0">Online payment is unavailable for this invoice. Contact {{ $workspace->name }} for payment instructions.</p>
            @elseif($active)
                <p>Checkout started for {{ $money($active->amount) }}. If you already paid, wait for confirmation and refresh before trying again.</p>
                @if($active->checkout_url && isset($providers[$active->provider]) && $active->amount <= $invoice->balance)
                    <form method="post" action="{{ route($prefix.'checkout',$token) }}">
                        @csrf
                        <input type="hidden" name="amount" value="{{ App\Services\Ledger::format($active->amount,$invoice->currency,false) }}">
                        <button class="btn btn-primary" name="provider" value="{{ $active->provider }}">Resume {{ $providers[$active->provider] }} checkout</button>
                    </form>
                @endif
                <a class="d-inline-block mt-2" href="{{ route($prefix.'show',$token) }}">Refresh payment status</a>
                <div class="small text-body-secondary">Checkout window ends {{ $active->expires_at }} UTC.</div>
            @else
                <form method="post" action="{{ route($prefix.'checkout',$token) }}">
                    @csrf
                    <label class="w-100">Amount in {{ $invoice->currency }}
                        <input class="form-control" name="amount" inputmode="decimal" maxlength="16" required value="{{ App\Services\Ledger::format($plan?->state==='active' ? $timeline->firstWhere('remaining','>',0)['remaining'] : $invoice->balance-$discount,$invoice->currency,false) }}">
                    </label>
                    <p class="small text-body-secondary mt-2">Pay in full or enter a smaller amount.
                        @if(isset($providers['simulation'])) Demo only. No money will move.
                        @elseif(!app()->isProduction()) Payment provider test mode. Use test payment details only.
                        @else Your payment provider handles card details.
                        @endif</p>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($providers as $key=>$name)
                            <button class="btn btn-primary" name="provider" value="{{ $key }}">{{ $key === 'simulation' ? 'Simulate payment' : 'Pay with '.$name.' ↗' }}</button>
                        @endforeach
                    </div>
                </form>
            @endif
        </section>
        <details class="panel p-4">
            <summary class="fw-bold">Promise a payment, request more time or dispute a charge</summary>
            <form method="post" action="{{ route($prefix.'reply',$token) }}" class="mt-3">
                @csrf
                <label class="w-100">Reason
                    <select class="form-select" name="kind" id="portal-kind">
                        <option value="extension">Request an extension</option>
                        <option value="promise">Promise a payment</option>
                        <option value="dispute">Dispute a charge</option>
                    </select>
                </label>
                <div id="promise-fields" class="row g-2 mt-1">
                    <label class="col-sm-6">Promised amount ({{ $invoice->currency }})<input class="form-control" name="amount" inputmode="decimal"></label>
                    <label class="col-sm-6">Payment date<input class="form-control" type="date" name="promised_on" min="{{ now($workspace->timezone)->toDateString() }}"></label>
                </div>
                <label class="w-100 my-3">Message for {{ $workspace->name }}
                    <textarea class="form-control" rows="3" name="body" maxlength="1500" required></textarea>
                </label>
                <p class="small text-body-secondary">Leave out bank and card details. The business will review your request.</p>
                <button class="btn btn-primary">Send for review</button>
            </form>
        </details>
    @endif
    <details class="panel p-3 mt-3">
        <summary>{{ __('Reminder preferences') }}</summary>
        <form class="d-flex gap-2 flex-wrap mt-3" method="post" action="{{ route($prefix.'unsubscribe',$token) }}" data-confirm="{{ __('Stop reminders for this channel across this business?') }}">
            @csrf
            <button name="channel" value="voice" class="btn border">{{ __('Stop voice calls') }}</button>
            <button name="channel" value="email" class="btn border">{{ __('Stop email reminders') }}</button>
            <button name="channel" value="whatsapp" class="btn border">{{ __('Stop WhatsApp reminders') }}</button>
        </form>
    </details>
</div>
<footer class="portal mx-auto text-break small text-body-secondary mt-3">{{ $workspace->brand?->footer }}</footer>
@endsection
