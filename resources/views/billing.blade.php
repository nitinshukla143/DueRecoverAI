@extends('layouts.workspace')
@section('title','Billing')
@section('workspace')
@php
    $plans=config('billing.plans');
    $covered=!$current && $plan!=='free';
    $labels=['customers'=>'Customers','invoices'=>'Invoices / month','ai'=>'AI requests / month'];
@endphp
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h1 class="me-auto">Billing &amp; usage</h1>
    <a class="btn border" href="#history">Billing history ↓</a>
</div>
@if($covered)<p class="alert alert-info">Included in the primary workspace subscription. <a href="{{ route('agency') }}">Agency overview</a></p>@endif
<section class="panel p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><p class="eyebrow mb-1">CURRENT PLAN</p><h2 class="h3 fw-bold">{{ ucfirst($plan) }}</h2></div>
        @if($current)
            <div>{{ ucfirst($current->provider) }} · Paid through {{ Illuminate\Support\Carbon::parse($current->paid_until,'UTC')->tz($workspace->timezone)->format('j M Y H:i') }}</div>
        @endif
    </div>
    <div class="row g-4 my-1">
        @foreach($usage as $resource=>$count)
            @php($limit=$plans[$plan][$resource])
            <div class="col-md-4">
                <p class="mb-1 small">{{ $labels[$resource] }}</p>
                <strong>{{ number_format($count) }} / {{ number_format($limit) }}</strong>
                <div class="progress mt-2" role="progressbar" aria-label="{{ $labels[$resource] }}" aria-valuenow="{{ min($count,$limit) }}" aria-valuemax="{{ $limit }}" style="height:7px">
                    <div class="progress-bar {{ $count >= $limit ? 'bg-warning' : '' }}" style="width:{{ min(100,100*$count/$limit) }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-body-secondary mt-4 mb-0">Invoice and AI limits reset on {{ now($workspace->timezone)->startOfMonth()->addMonth()->format('j M Y') }} in {{ $workspace->timezone }}. Customers count until removed. Each OpenAI attempt counts. Local templates and manual review are free.</p>
    @if($renewal)
        @unless($current)<p class="alert alert-warning mt-3">Awaiting a verified payment or renewal. Your existing records remain accessible on Free.</p>@endunless
        @if($renewal->cancel_requested)
            <p class="mt-3 mb-0">Cancellation requested. Renewal will stop at the end of the billing period.</p>
        @else
            <details class="mt-3">
                <summary>Manage renewal</summary>
                <form class="mt-3" method="post" action="{{ route('billing.cancel') }}">
                    @csrf
                    <input type="hidden" name="reference" value="{{ $renewal->reference }}">
                    <label><input class="form-check-input" type="checkbox" name="confirm" value="1" required> Stop renewal at the end of the current period.</label>
                    <button class="btn btn-outline-danger mt-2 d-block">Cancel renewal</button>
                </form>
            </details>
        @endif
    @endif
</section>
@if($pending)
    <div class="alert alert-info">
        <strong>{{ ucfirst($pending->plan) }} checkout pending</strong>
        <p>Paid access starts after payment confirmation. This checkout expires at {{ $pending->expires_at }} UTC.</p>
        @if($pending->checkout_url)<a href="{{ $pending->checkout_url }}" rel="noreferrer">Continue with {{ ucfirst($pending->provider) }} →</a>
        @else Check your provider account before retrying. @endif
    </div>
@endif
<h2 class="h5">Monthly subscriptions</h2>
<p class="small text-body-secondary">Stripe bills in USD. Razorpay bills in INR. Both options renew monthly. Choose one provider. Plan changes are available after the current subscription ends.</p>
<div class="row g-3 mb-4">
    @foreach($plans as $key=>$option)
        @continue(isset($option['workspaces']) && $primary!==$workspace->id && !$covered)
        <div class="col-sm-6">
            <section class="panel h-100 p-4 {{ $plan===$key?'border-primary':'' }}">
                <div class="d-flex align-items-center gap-2 flex-wrap"><h3 class="h5 mb-0 fw-bold">{{ ucfirst($key) }}</h3>
                    @if($plan===$key)<span class="badge text-bg-primary">Current</span>@endif
                </div>
                <p class="fs-4 my-3 fw-semibold">${{ $option['usd'] }} <small class="fs-6 text-body-secondary">/ month @if($key!=='free') · ₹{{ number_format($option['inr']) }} / month @endif</small></p>
                @isset($option['workspaces'])<p>Up to {{ $option['workspaces'] }} businesses · limits per workspace · custom client domains</p>@endisset
                @foreach($labels as $resource=>$label)
                    <div class="d-flex justify-content-between gap-2 small border-top py-2"><span>{{ $label }}</span><strong>{{ number_format($option[$resource]) }}</strong></div>
                @endforeach
                @if($key!=='free' && !$pending && !$renewal && !$covered)
                    <form method="post" action="{{ route('billing.checkout') }}" class="d-flex flex-wrap gap-2 mt-3">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $key }}">
                        @foreach(['stripe'=>'Stripe','razorpay'=>'Razorpay'] as $provider=>$name)
                            <button class="btn btn-outline-primary flex-grow-1" name="provider" value="{{ $provider }}" @disabled(!App\Services\BillingGateway::configured($provider,$key))>{{ $name }} →</button>
                        @endforeach
                    </form>
                @endif
            </section>
        </div>
    @endforeach
</div>
@if(!$pending && !$renewal)<p class="small text-body-secondary">Disabled payment options require provider configuration. Review the amount and renewal terms at checkout.</p>@endif
<section class="panel p-4" id="history">
    <h2 class="h5">Billing history</h2>
    @forelse($history as $event)
        <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center border-top py-3">
            <div class="text-break"><strong>{{ ucfirst($event->plan) }} · {{ ucfirst($event->provider) }}</strong>
                <div class="small text-body-secondary">{{ $event->occurred_at }} UTC · {{ $event->payment_id }}</div>
            </div>
            <div>{{ ucfirst($event->type) }} @if($event->amount!==null) · {{ $event->currency }} {{ App\Services\Ledger::format($event->amount,$event->currency) }} @endif</div>
        </div>
    @empty
        <p class="text-body-secondary mb-0">Confirmed subscription events will appear here.</p>
    @endforelse
    {{ $history->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
