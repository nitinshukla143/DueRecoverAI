@extends('layouts.workspace')
@section('title','Bank connections')
@section('workspace')
@php
    $money=fn($amount,$code)=>($amount<0?'−':'').App\Services\Regional::money(abs((int)$amount),$code);
@endphp
<div class="d-flex align-items-center flex-wrap gap-2 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Open Banking · {{ $workspace->name }}</p><h1>Bank connections</h1></div>
    <a class="btn border" href="{{ route('bank') }}">Bank reconciliation</a>
</div>
@foreach($feeds as $feed)
    <article class="panel p-4 mb-3 text-break">
        <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
            <h2 class="h5 mb-0 me-auto">{{ $feed->account }} · {{ $feed->currency }}</h2>
            <span class="small">{{ ucfirst($feed->mode) }}</span>
            <span class="badge {{ $feed->state==='balanced'?'text-bg-success':(in_array($feed->state,['difference','attention'])?'text-bg-warning':'text-bg-light') }}">{{ ucfirst($feed->state) }}</span>
        </div>
        <p class="small text-body-secondary">Opening {{ $money($feed->opening,$feed->currency) }} on {{ $feed->starts_on }} · {{ $feed->synced_at?'Last sync '.$feed->synced_at.' UTC':'Awaiting first sync' }}</p>
        @if($feed->synced_at)
            <div class="row g-3 mb-3">
                @foreach(['Booked balance'=>$feed->current,'Expected balance'=>$feed->expected,'Difference'=>$feed->current-$feed->expected] as $label=>$value)
                    <div class="col-sm-4"><div class="small text-body-secondary">{{ $label }}</div><strong class="fs-5">{{ $money($value,$feed->currency) }}</strong></div>
                @endforeach
            </div>
        @endif
        @if($feed->state==='difference')<p>Compare the opening balance and posted transactions with your statement. Refresh after any posting delay.</p>@endif
        @if($feed->state==='expired')<p>Consent has expired. Reconnect with the original opening details to resume.</p>@endif
        @if($feed->state==='attention')<p>Refresh failed. Previous figures may be stale. Check provider availability, transaction IDs and consent before reconnecting.</p>@endif
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <a class="btn btn-sm border" href="{{ route('bank',['account'=>$feed->account]) }}">View transactions</a>
            @if(!in_array($feed->state,['disconnected','expired']))
                @if($mode===$feed->mode)
                    <form action="{{ route('feeds.manage',$feed->id) }}" method="post">@csrf<button class="btn btn-primary btn-sm" name="action" value="sync">Refresh now</button></form>
                @endif
                <details class="small ms-auto"><summary>Disconnect</summary>
                    <form method="post" action="{{ route('feeds.manage',$feed->id) }}">
                        @csrf<label><input name="confirm" type="checkbox" value="1" required> Stop syncing and erase local tokens. Keep statement history.</label>
                        <button class="btn btn-sm btn-outline-danger" name="action" value="disconnect">Remove access</button>
                    </form>
                </details>
            @endif
        </div>
    </article>
@endforeach
    {{ $feeds->withQueryString()->links('pager') }}
<section class="panel p-4">
    <h2 class="h5">Connect a bank account</h2>
    @if(!$mode)
        <p>TrueLayer is disabled. Configure provider credentials and the callback URL to enable read-only access. Statement imports are available now.</p>
        <a class="btn btn-primary" href="{{ route('bank') }}">Import a statement</a>
    @else
        <p class="small">{{ $mode==='simulation'?'Fictional USD account with one 650.00 deposit. No bank connection is made.':'TrueLayer · '.ucfirst($mode).' · Share one account per connection. Authorize access at your bank.' }}</p>
        <p class="small text-body-secondary">Enter the balance immediately before the first day of a new period. Avoid overlap with manual imports. Use the same opening details when reconnecting.</p>
        <form method="post" action="{{ route('feeds.connect') }}">
            @csrf
            <div class="row g-3 mb-3">
                <label class="col-sm-4">First day<input class="form-control" type="date" name="starts_on" max="{{ $today }}" value="{{ $today }}" required></label>
                <label class="col-sm-4">Currency<select class="form-select" name="currency">
                    @foreach($mode==='simulation'?['USD']:['GBP','EUR','USD','AUD'] as $currency)
                        <option @selected($currency===$workspace->currency)>{{ $currency }}</option>
                    @endforeach
                </select></label>
                <label class="col-sm-4">Opening balance<input class="form-control" inputmode="decimal" name="opening" required value="{{ $mode==='simulation'?'1000.00':'' }}"></label>
            </div>
            <label class="small d-block mb-3"><input name="consent" type="checkbox" class="form-check-input" value="1" required> Allow read-only balance and transaction sync every six hours and automatic matching until disconnection or consent expiry.</label>
            <button class="btn btn-primary">{{ $mode==='simulation'?'Simulate connection':'Continue to TrueLayer' }}</button>
        </form>
    @endif
</section>
<section class="panel p-4 mt-3">
    <h2 class="h5">Authorized data sources</h2>
    <p class="small">Use an existing provider authorization. Start after your last manual statement to avoid overlapping transactions.</p>
    @foreach(App\Services\GlobalBank::NAMES as $code=>$label)
        @php($source=$sources->get($code))
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center"><strong class="me-auto">{{ $label }}</strong>
                <span class="badge text-bg-light">{{ ucfirst($source->state??($global->configured($workspace->id,$code)?'ready':'setup required')) }}</span>
            </div>
            @if($source)
                <p class="small my-2"><a href="{{ route('bank',['account'=>$source->account]) }}">{{ $source->account }}</a> · {{ $source->synced_at?'Last import '.$source->synced_at.' UTC':'No successful import yet' }}</p>
                @if($source->state==='attention')<p>Check provider access, account mapping and transaction history.</p>@endif
            @endif
            @if($global->configured($workspace->id,$code))
                <form method="post" action="{{ route('bank.provider',$code) }}" class="d-flex flex-wrap align-items-end gap-2 mt-2 small">
                    @csrf<label>First day<input type="date" class="form-control" required name="starts_on" max="{{ $today }}" value="{{ $source->starts_on??$today }}" @readonly($source)></label>
                    <label><input name="consent" value="1" type="checkbox" required> I authorize {{ $code==='setu'?'this completed session import':'daily read-only imports' }}.</label>
                    <button class="btn btn-sm btn-primary" name="action" value="sync">Import now</button>
                </form>
            @endif
            @if($source && $source->state!=='paused' && $code!=='setu')
                <form action="{{ route('bank.provider',$code) }}" method="post">@csrf<button class="btn btn-sm border mt-2" name="action" value="pause">Pause imports</button></form>
            @endif
        </article>
    @endforeach
</section>
@endsection
