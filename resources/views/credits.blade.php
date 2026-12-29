@extends('layouts.workspace')
@section('title','Communication credits')
@section('workspace')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
<h1>Communication credits</h1><a href="{{ route('billing') }}">Back to billing</a>
</div>
@if(!config('billing.credits.enabled'))
<p class="alert alert-info">Prepaid metering is off. Purchases and deductions are disabled.</p>
@endif
<p>One credit covers one live customer reminder or voice call accepted by the provider, even if the recipient never answers. Practice, simulation and email are free. Uncertain requests stay on hold for review.</p>
<div class="row g-3 mb-4">
@foreach(config('billing.credits.packs') as $channel=>$pack)
    @php($balance=$balances[$channel]??0)
    <div class="col-lg-6"><section class="panel p-4 h-100">
        <h2 class="h5">{{ $channel==='voice'?'AI voice calls':'WhatsApp reminders' }}</h2>
        <p><strong class="display-6 fw-semibold">{{ number_format($balance) }}</strong> available</p>
        @if(config('billing.credits.enabled'))
            @if($balance<=$pack['low'])<p class="alert alert-warning" role="alert">{{ $balance?'Low balance.':'Out of credits.' }} Jobs without credit will be skipped.</p>@endif
            @if(!App\Services\CommunicationCredits::supported($workspace->id,$channel))
            <p>Enable live delivery for this workspace before purchasing.</p>
            @else
            <form method="post"  action="{{ route('credits.buy') }}" class="vstack gap-2">@csrf
                <input type="hidden" name="channel" value="{{ $channel }}">
                <strong>Add {{ $pack['units'] }} credits · one-time purchase</strong>
                @foreach(['stripe'=>'USD','razorpay'=>'INR'] as $provider=>$currency)
                <button class="btn btn-outline-primary" name="provider" value="{{ $provider }}" @disabled(!App\Services\CommunicationCredits::available($provider))>{{ ucfirst($provider) }} · {{ $currency }} {{ App\Services\Ledger::format($pack[$currency],$currency) }}</button>
                @endforeach
                <small>Disabled options require provider setup. Refresh after payment for verified credits.</small>
            </form>
            @endif
        @endif
    </section></div>
@endforeach
</div>
<section class="panel p-4 mb-4">
<h2 class="h4">Purchase history</h2>
<p>Promotional WhatsApp credits granted to date · {{ number_format($bonus) }}</p>
@forelse($orders as $order)
<div class="border-top py-2 text-break">{{ $order->created_at }} UTC · {{ $order->units }} {{ ucfirst($order->channel) }} · {{ $order->currency }} {{ App\Services\Ledger::format($order->amount,$order->currency) }} · {{ ucfirst($order->provider) }}
<strong>{{ $order->status==='pending' && $order->expires_at<now()->toDateTimeString()?'Expired':ucfirst($order->status) }}</strong>
<small class="d-block">{{ $order->payment_id ?? $order->reference }}</small></div>
@empty<p>No credit purchases yet.</p>@endforelse
{{ $orders->withQueryString()->links('pager') }}
</section>
<section class="panel p-4">
<h2 class="h4">Usage history</h2>
@forelse($usage as $entry)
<div class="border-top py-2">{{ $entry->created_at }} UTC · {{ ucfirst($entry->channel) }} #{{ $entry->source_id }} · 1 credit <strong>{{ $entry->status }}</strong></div>
@empty<p>No metered activity yet.</p>@endforelse
{{ $usage->withQueryString()->links('pager') }}
</section>
@endsection
