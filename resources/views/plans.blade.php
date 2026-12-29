@extends('layouts.app')
@section('title','Plans and pricing')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Plans and pricing</p>
    <h1 class="fw-bold">How many invoices <span>do you send?</span></h1>
    <p class="text-body-secondary">Start free. Compare monthly limits per workspace before upgrading.</p>
</header>
<div class="row g-3">
    @foreach(config('billing.plans') as $key=>$plan)
        <div class="col-md-6 col-xl-4">
            <article class="panel plan-option p-4 h-100 d-flex flex-column {{ $key==='free'?'featured':'' }}">
                <h2 class="h4 fw-bold">{{ ucfirst($key) }}</h2>
                <p><strong class="fs-3">{{ $key==='free'?'$0 / month':'$'.number_format($plan['usd']) }}</strong>
                    @if($key!=='free') or ₹{{ number_format($plan['inr']) }} / month @endif
                </p>
                @if($key!=='free')
                    @foreach(['stripe'=>'usd','razorpay'=>'inr'] as $provider=>$unit)
                        @if(App\Services\BillingGateway::configured($provider,$key,'annual'))
                            <p class="small mb-2">{{ $unit==='usd'?'$':'₹' }}{{ number_format($plan[$unit]*12) }} / year upfront</p>
                        @endif
                    @endforeach
                @endif
                <dl class="mb-3">
                    @foreach(['invoices'=>'Invoices / month','customers'=>'Customers','ai'=>'AI requests / month'] as $field=>$label)
                        <div class="d-flex justify-content-between border-top py-2"><dt class="fw-normal">{{ $label }}</dt><dd class="mb-0 fw-semibold">{{ number_format($plan[$field]) }}</dd></div>
                    @endforeach
                </dl>
                @isset($plan['workspaces'])<p class="small">Up to {{ $plan['workspaces'] }} businesses · Custom client domains</p>@endisset
                <div class="mt-auto">
                @if($key==='free')
                    <a href="{{ auth()->check()?route('dashboard'):route('register') }}" class="btn btn-light w-100">{{ auth()->check()?'Open dashboard':'Create free workspace' }}</a>
                @elseif(App\Services\BillingGateway::configured('stripe',$key)||App\Services\BillingGateway::configured('razorpay',$key)||App\Services\BillingGateway::configured('stripe',$key,'annual')||App\Services\BillingGateway::configured('razorpay',$key,'annual'))
                    <a href="{{ auth()->check()?route('billing'):route('register',['plan'=>$key]) }}" class="btn btn-outline-primary w-100">{{ auth()->check()?'Review in Billing':'Start on Free' }}</a>
                @else
                    <span class="small text-body-secondary">Paid checkout unavailable</span> <a href="{{ auth()->check()?route('billing').'#support':route('register',['plan'=>$key]) }}">Request a pilot</a>
                @endif
                </div>
            </article>
        </div>
    @endforeach
</div>
<p class="text-body-secondary small text-center mt-4">USD via Stripe and INR via Razorpay where available. Confirm the currency and recurring price in Billing. AI requests require an enabled provider.</p>
<div class="text-center mt-4"><a href="{{ route('help') }}">Questions about limits or renewals?</a></div>
@endsection
