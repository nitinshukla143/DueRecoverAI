@extends('layouts.app')
@section('title','Plans and pricing')
@section('description','Compare monthly customer, invoice and AI allowances for one business or an agency. Estimate your cost in USD or INR.')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Plans and pricing</p>
    <h1 class="fw-bold">Find a plan for <span>your workload.</span></h1>
    <p class="text-body-secondary">Start free with invoicing, inventory, supplier tracking and the general ledger. Upgrade for higher limits or to manage client businesses together.</p>
</header>
<section class="panel p-4 mb-4" id="estimate">
    <h2 class="h4 fw-bold">Estimate your monthly price</h2>
    <p>Use your busiest workspace. For two businesses we compare two identical workspace plans with a shared agency plan. Larger portfolios use shared plans.</p>
    <form action="{{ route('plans') }}#estimate" method="get" class="row g-3 align-items-end">
        @foreach($limits as $name=>$label)
            <label class="col-6 col-lg-3">{{ $label }}<input class="form-control mt-1" type="number" name="{{ $name }}" required min="{{ $name==='workspaces'?1:0 }}" max="999999" value="{{ $estimate[$name]??($name==='workspaces'?1:0) }}"></label>
        @endforeach
        <div class="col-12 d-flex flex-wrap align-items-center gap-3">
            <button class="btn btn-primary">Find my plan</button>
            @if($invalid)
                <span role="alert">Use whole numbers from 0 to 999,999 and at least one business.</span>
            @elseif($match)
                <strong>{{ ucfirst($match) }} {{ $quantity===2?'× 2 workspaces':'fits your usage' }} · USD {{ number_format($plans[$match]['usd']*$quantity) }} or ₹{{ number_format($plans[$match]['inr']*$quantity) }} per month</strong>
                <a href="#plan-{{ $match }}">See limits ↓</a>
            @elseif($estimate)
                <span>These needs exceed the listed plans. <a href="{{ route('contact') }}">Discuss capacity</a></span>
            @endif
        </div>
    </form>
</section>
<p class="small text-body-secondary">Count each saved customer once, even if you send them several invoices. Invoice and AI allowances reset monthly in your workspace time zone. Annual billing, where enabled, charges twelve months upfront.</p>
<div class="row g-3">
    @foreach($plans as $key=>$plan)
        <div class="col-md-6 col-xl-4">
            <article id="plan-{{ $key }}" class="panel plan-option {{ $key===$match?'border border-2 border-primary':'' }} p-4 h-100 d-flex flex-column {{ $key==='free'?'featured':'' }}">
                <h2 class="h4 fw-bold">{{ ucfirst($key) }}</h2>
                <p>{{ ['free'=>'Test your first invoices','starter'=>'Run a small client list','professional'=>'Manage recurring client work','business'=>'Handle higher invoice volume','reseller'=>'Manage a client portfolio','enterprise'=>'Support a larger agency'][$key] ?? 'Workspace subscription' }}</p>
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
<p class="text-body-secondary small text-center mt-4">Optional WhatsApp and voice credits are separate where enabled. USD via Stripe and INR via Razorpay where available. Confirm the currency and recurring price in Billing. AI requests require an enabled provider.</p>
<div class="text-center mt-4"><a href="{{ route('help') }}">Questions about limits or renewals?</a></div>
@endsection
