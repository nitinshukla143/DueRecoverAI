@extends('layouts.workspace')
@section('title','Billing')
@section('workspace')
@php
    $plans=config('billing.plans');
    $covered=!$trial && !$current && $plan!=='free';
    $labels=['customers'=>'Customers','invoices'=>'Invoices / month','ai'=>'AI requests / month'];
@endphp
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h1 class="me-auto">Billing &amp; usage</h1>
    <a class="btn btn-outline-primary" href="{{ route('credits') }}">Communication credits</a>
    @if($first)<a class="btn border" href="{{ route('sales') }}">Sales proposal</a>@endif
    <a class="btn border" href="#history">Billing history ↓</a>
</div>
@php($subscribed=$workspace->retention_opted_at && $workspace->retention_recipient===App\Services\Retention::recipient(auth()->id(),auth()->user()->email))
<details class="panel p-3 mb-3">
    <summary>Subscription emails · {{ $subscribed?'On':'Off' }}</summary>
    <p class="mt-2">Receive a mid-trial guide, trial expiry reminders, failed-payment notices and invitations to return. You can unsubscribe here at any time. We record reviews you confirm from an email.</p>
    <form method="post" action="{{ route('retention.preferences') }}">@csrf
        <button class="btn btn-outline-primary" name="enabled" value="{{ $subscribed?0:1 }}">{{ $subscribed?'Unsubscribe':'Subscribe to these emails' }}</button>
    </form>
</details>
@if($trial)
<p class="alert alert-info">Professional trial ends {{ auth()->user()->trial_ends_at->tz($workspace->timezone)->toDateString() }}. No automatic charge.</p>
@elseif($eligible)
<form class="panel p-3 mb-3" method="post" action="{{ route('billing.trial') }}">@csrf
@if(auth()->user()->hasVerifiedEmail())
<button name="confirm" value="1" class="btn btn-primary">Try Professional for 14 days</button> Returns to Free automatically. No card needed.
@else Verify your email in Account security to try Professional for 14 days. @endif
</form>
@endif
<details class="panel p-3 mb-3" id="support">
<summary>Request a plan change, pilot or add-on {{ auth()->user()->requested_plan ? '· Interested in '.ucfirst(auth()->user()->requested_plan) : '' }}</summary>
<form method="post" action="{{ route('growth.store') }}" class="row g-3 mt-1">@csrf
<label class="col-md-6">Request<select name="kind" class="form-select">@foreach(['payment'=>'Payment assistance','change'=>'Change plan','annual'=>'Annual pricing','pilot'=>'Assisted pilot','partner'=>'Accounting partnership','whatsapp'=>'WhatsApp credits','voice'=>'Voice credits','migration'=>'Import assistance'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label class="col-md-6">Plan<select name="plan" class="form-select">@foreach(array_keys($plans) as $key)<option @selected($key===(auth()->user()->requested_plan ?? $plan)) value="{{ $key }}">{{ ucfirst($key) }}</option>@endforeach</select></label>
<label>Notes · omit private information<textarea name="message" maxlength="500" class="form-control"></textarea></label>
<div><button class="btn btn-outline-primary">Request review</button> Replaces any open request of this type. No automatic changes or charges.</div>
</form></details>
@if($covered)<p class="alert alert-info">Included in the primary workspace subscription. <a href="{{ route('agency') }}">Agency overview</a></p>@endif
<section class="panel p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><p class="eyebrow mb-1">CURRENT PLAN</p><h2 class="h3 fw-bold">{{ ucfirst($plan) }}</h2></div>
        @if($current)
            <div>{{ ucfirst($current->provider) }} · {{ ucfirst($current->cycle) }} · Paid through {{ Illuminate\Support\Carbon::parse($current->paid_until,'UTC')->tz($workspace->timezone)->format('j M Y H:i') }}</div>
        @endif
    </div>
    <div class="row g-4 my-1">
        @foreach($usage as $resource=>$count)
            @php($limit=$plans[$plan][$resource])
            <div class="col-md-4">
                <p class="mb-1 small">{{ $labels[$resource] }}</p>
                <strong>{{ number_format($count) }} / {{ number_format($limit) }}</strong>
                @if($count >= $limit*0.8)<a class="small" href="#support">Review capacity</a>@endif
                <div class="progress mt-2" role="progressbar" aria-label="{{ $labels[$resource] }}" aria-valuenow="{{ min($count,$limit) }}" aria-valuemax="{{ $limit }}" style="height:7px">
                    <div class="progress-bar {{ $count >= $limit ? 'bg-warning' : '' }}" style="width:{{ min(100,100*$count/$limit) }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-body-secondary mt-4 mb-0">Invoice and AI limits reset on {{ now($workspace->timezone)->startOfMonth()->addMonth()->format('j M Y') }} in {{ $workspace->timezone }}. Customers count until removed. Each OpenAI attempt counts. Local templates and manual review are free.</p>
    @if($renewal)
        @if($failure)
        <div class="alert alert-warning mt-3">
            <p>Your latest payment failed. Check the existing subscription before starting a new checkout.</p>
            @if($renewal->provider==='stripe' && $failure->failed_invoice)
                <form action="{{ route('retention.recover') }}" method="post">@csrf<button class="btn btn-primary">Review unpaid invoice on Stripe</button></form>
            @else
                <a href="#support">Request payment assistance</a>
            @endif
        </div>
        @endif
        @if($renewal->next_plan)
            <p class="alert alert-info mt-3">{{ ucfirst($renewal->next_plan) }} · {{ $renewal->change_state==='scheduled'?'Scheduled for renewal':'Awaiting provider confirmation. Contact support before retrying.' }} Limits change only after verified payment.</p>
        @endif
        @if($renewal->provider_id)<form method="post" action="{{ route('billing.review') }}">@csrf<button class="btn btn-outline-primary mt-2">Check provider status</button></form>@endif
        @unless($current)<p class="alert alert-warning mt-3">Awaiting a verified payment or renewal. Your existing records remain accessible on Free.</p>@endunless
        @if($renewal->cancel_requested)
            <p class="mt-3 mb-0">Cancellation requested. Renewal will stop at the end of the billing period.</p>
        @else
            <details class="mt-3">
                <summary>Manage renewal</summary>
                <aside class="alert alert-light mt-3">
                    <strong>Need a different fit?</strong>
                    @if($plan!=='starter' && !$renewal->next_price)
                        <a href="#plans">Compare lower-cost plans</a> or
                    @endif
                    <a href="{{ route('support') }}">ask for help with setup or features</a>. You can cancel below without contacting us.
                </aside>
                <form class="mt-3" method="post" action="{{ route('billing.cancel') }}">
                    @csrf
                    <input type="hidden" name="reference" value="{{ $renewal->reference }}">
                    <label class="d-block mb-3">Why are you leaving? (optional)
                    <select class="form-select" name="reason"><option value="">Prefer not to say</option><option value="price">Price</option><option value="usage">Low usage</option><option value="features">Missing features</option><option value="support">Support</option><option value="other">Other</option></select></label>
                    <label><input class="form-check-input" type="checkbox" name="confirm"  value="1" required> Stop renewal at the end of the current period.</label>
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
<h2 id="plans" class="h5">Monthly and annual subscriptions</h2>
@if($suggested)
    <aside class="alert alert-info">
        <strong>{{ ucfirst($suggested) }} fits your current usage</strong>
        <p class="mb-1">This is the lowest standard tier with over 20% spare capacity across all three limits. Check feature needs before changing plans.</p>
        @foreach($labels as $resource=>$label)
            <span class="d-inline-block me-3">{{ $label }} · {{ $usage[$resource] }} / {{ $plans[$suggested][$resource] }}</span>
        @endforeach
    </aside>
@endif
<p class="small text-body-secondary">Stripe bills in USD. Razorpay bills in INR. Annual checkout bills twelve months upfront. Usage allowances still reset monthly. Changes keep the current provider and billing interval. To switch intervals, end renewal and wait until coverage expires.</p>
<div class="row g-3 mb-4">
    @foreach($plans as $key=>$option)
        @continue(isset($option['workspaces']) && $primary!==$workspace->id && !$covered)
        <div class="col-sm-6">
            <section class="panel h-100 p-4 {{ $plan===$key?'border-primary':'' }}">
                <div class="d-flex align-items-center gap-2 flex-wrap"><h3 class="h5 mb-0 fw-bold">{{ ucfirst($key) }}</h3>
                    @if($suggested===$key)<span class="badge text-bg-success">Usage fit</span>@endif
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
                        @if(config('billing.credits.enabled') && config('billing.retention.code') && config('billing.retention.units')>0 && App\Services\CommunicationCredits::supported($workspace->id,'whatsapp'))
                            <label class="small w-100">Optional coupon · {{ config('billing.retention.units') }} bonus WhatsApp credits after payment. Full price applies.<input class="form-control" name="coupon" maxlength="40"></label>
                        @endif
                        @foreach(['stripe'=>'Stripe','razorpay'=>'Razorpay'] as $provider=>$name)
                            <button class="btn btn-outline-primary flex-grow-1" name="provider" value="{{ $provider }}" @disabled(!App\Services\BillingGateway::configured($provider,$key))>{{ $name }} →</button>
                        @endforeach
                    </form>
                    @if(App\Services\BillingGateway::configured('stripe',$key,'annual') || App\Services\BillingGateway::configured('razorpay',$key,'annual'))
                    <form method="post" action="{{ route('billing.checkout') }}" class="mt-3 border-top pt-3">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $key }}">
                        @if(config('billing.credits.enabled') && config('billing.retention.code') && config('billing.retention.units')>0 && App\Services\CommunicationCredits::supported($workspace->id,'whatsapp'))
                            <label class="small w-100">Optional coupon · {{ config('billing.retention.units') }} bonus WhatsApp credits after payment. Full price applies.<input class="form-control" name="coupon" maxlength="40"></label>
                        @endif
                        <input type="hidden" name="cycle" value="annual">
                        <p class="small">Annual · billed upfront</p>
                        @foreach(['stripe'=>'Stripe','razorpay'=>'Razorpay'] as $provider=>$name)
                            @if(App\Services\BillingGateway::configured($provider,$key,'annual'))
                            <button class="btn btn-outline-primary mb-2" name="provider" value="{{ $provider }}">{{ $name }} · {{ $provider==='stripe'?'$'.number_format(12*$option['usd']):'₹'.number_format(12*$option['inr']) }} / year</button>
                            @endif
                        @endforeach
                    </form>
                    @endif
                @elseif($current && $current->status==='active' && !$current->cancel_requested && !$current->next_price && $key!=='free' && $key!==$plan && App\Services\BillingGateway::configured($current->provider,$key,$current->cycle))
                    @php($cost=($current->provider==='stripe'?$option['usd']:$option['inr'])*($current->cycle==='annual'?12:1))
                    <form method="post" action="{{ route('billing.change') }}" class="border-top pt-3 mt-3">
                        @csrf
                        <input type="hidden" name="reference" value="{{ $current->reference }}">
                        <input type="hidden" name="plan" value="{{ $key }}">
                        <label class="small"><input type="checkbox" required name="confirm" value="1"> Renew at {{ $current->provider==='stripe'?'USD':'INR' }} {{ number_format($cost) }} {{ $current->cycle }}. New limits apply after payment. No prorated charge.</label>
                        <button class="btn btn-outline-primary mt-2">Switch to {{ ucfirst($key) }} at renewal</button>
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
            <div class="text-break"><strong>{{ ucfirst($event->event_plan ?? $event->plan) }} · {{ ucfirst($event->cycle) }} · {{ ucfirst($event->provider) }}</strong>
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
