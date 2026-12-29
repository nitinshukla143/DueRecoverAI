@extends('layouts.workspace')
@section('title','Financial scenarios')
@section('workspace')
@php
    $money=fn($v)=>$v===null?'—':(($v<0?'−':'').App\Services\Regional::money(abs((int)$v),$currency));
    $url=route('scenarios.store');
    $plan=route('cash.plan',['currency'=>$currency]);
    $actual=$base['weeks'][4]['balance'];
@endphp
<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
    <div class="me-auto"><p class="eyebrow mb-2">Cash planning · {{ $currency }}</p><h1>What-if scenarios</h1></div>
    <a class="btn border" href="{{ $plan }}">Cash plan</a>
    <a class="btn btn-outline-primary" href="#alerts">Daily alerts</a>
</div>
<p class="small text-body-secondary">Compare five weeks against your current plan. Simulations never change real expenses, receipts or alert triggers.</p>
@if(!$base['trained'] || !$base['position'])
    <div class="alert alert-info">For a complete forecast, <a href="{{ $plan }}">confirm cash</a> and import at least four active weeks. Missing estimates contribute zero.</div>
@endif
@if($base['position'] && $base['position']->as_of<now($workspace->timezone)->subDays(7)->toDateString())
    <p class="alert alert-warning">The cash snapshot is over seven days old. Confirm the balance before interpreting these results.</p>
@endif
@if($saved->total())
    <nav class="d-flex gap-2 flex-wrap mb-3" aria-label="Saved scenarios">
        <a class="btn btn-sm border" href="{{ route('scenarios',['currency'=>$currency]) }}">Reset</a>
        @foreach($saved as $item)
            <a class="btn btn-sm text-break {{ ($scenario->id??0)===$item->id?'btn-primary':'border' }}" href="{{ route('scenarios',['currency'=>$currency,'scenario'=>$item->id]) }}">{{ $item->name }}</a>
        @endforeach
    {{ $saved->withQueryString()->links('pager') }}
    </nav>
@endif
<section class="panel p-4 mb-3">
    <h2 class="h5">Assumptions</h2>
    <form method="post" action="{{ $url }}" class="row g-3 align-items-end">
        @csrf<input type="hidden" name="currency" value="{{ $currency }}">
        <label class="col-6 col-lg-3">Inflow change %<input class="form-control" type="number" name="growth" min="-100" max="100" required value="{{ old('growth',$scenario->growth) }}"></label>
        <label class="col-6 col-lg-3">Delay in weeks<input class="form-control" type="number" name="delay" min="0" max="4" required value="{{ old('delay',$scenario->delay) }}"></label>
        <label class="col-6 col-lg-3">Flexible costs<select class="form-select" name="category">
            @foreach(App\Services\FinancialScenario::CATEGORIES as $category)<option @selected(old('category',$scenario->category)===$category)>{{ $category }}</option>@endforeach
        </select></label>
        <label class="col-6 col-lg-3">Reduction %<input class="form-control" type="number" name="cut" min="0" max="100" required value="{{ old('cut',$scenario->cut) }}"></label>
        <label class="col-sm-4">One-time cash change<input class="form-control" name="adjustment" value="{{ old('adjustment',($scenario->adjustment<0?'-':'').App\Services\Ledger::format(abs($scenario->adjustment),$currency,false)) }}" required></label>
        <label class="col-sm-3">Apply in week<input type="number" name="week" class="form-control" value="{{ old('week',$scenario->week) }}" min="1" max="5" required></label>
        <label class="col-sm-5">Scenario name<input class="form-control" name="name" maxlength="80" placeholder="Required to save" value="{{ old('name',$scenario->name??'') }}"></label>
        <div class="small text-body-secondary">Use a minus sign for a one-time cost. Expense cuts only apply above planned commitments. Saving the same name replaces its assumptions.</div>
        <div class="d-flex gap-2 flex-wrap"><button class="btn btn-primary" name="action" value="simulate">Simulate</button><button class="btn border" name="action" value="save">Save scenario</button></div>
    </form>
    @isset($scenario->id)
        <details class="small mt-3"><summary>Delete saved scenario</summary>
            <form action="{{ $url }}" method="post">
                @csrf<input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="scenario" value="{{ $scenario->id }}">
                <label><input type="checkbox" name="confirm" value="1" required> Delete {{ $scenario->name }}</label>
                <button class="btn btn-sm btn-outline-danger" name="action" value="delete">Delete</button>
            </form>
        </details>
    @endisset
</section>
<div class="row g-3 mb-3">
    @foreach(['Base closing'=>$actual,'Scenario closing'=>$result['closing'],'Lowest cash'=>$result['low'],'Potential savings'=>$result['savings']] as $label=>$value)
        <div class="col-6 col-xl-3"><div class="panel h-100 p-3 text-break {{ $loop->index===1?'featured':'' }}"><div class="small">{{ $label }}</div><strong class="fs-5">{{ $money($value) }}</strong></div></div>
    @endforeach
</div>
<section class="panel p-4 mb-3">
    <h2 class="h5">Recommended checks</h2>
    <ul class="small mb-0">@foreach($result['ideas'] as $idea)<li class="mt-2">{{ $idea }}</li>@endforeach</ul>
</section>
<section class="panel p-4 mb-3">
    <h2 class="h5">Weekly comparison · {{ $currency }}</h2>
    <div class="table-responsive">
        <table class="table text-end small text-nowrap mb-0">
            <thead><tr><th class="text-start">Week ending</th><th>Inflow</th><th>Outflow</th><th>One-time</th><th>Base cash</th><th>Scenario cash</th></tr></thead>
            <tbody>
                @foreach($result['weeks'] as $week)
                    <tr><td class="text-start">{{ $week['end'] }}</td>
                        @foreach(['income','expense','adjustment','base','balance'] as $key)
                            <td @class(['fw-bold'=>$key==='balance','text-danger'=>$key==='balance' && $base['position'] && $week[$key]<$base['position']->reserve])>{{ $money($week[$key]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
<section class="panel p-4" id="alerts">
    <h2 class="h5">Daily owner alerts</h2>
    <p class="small">Send an alert count only when the current {{ $currency }} plan needs review. Simulation records a preview without contacting anyone. Clear both channels and save to opt out.</p>
    <form method="post" action="{{ $url }}">
        @csrf<input type="hidden" name="currency" value="{{ $currency }}">
        @foreach($channels as $key=>$channel)
            <label class="d-block mb-2"><input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" @checked($channel['enabled']) @disabled($channel['mode']==='Setup required')> {{ $key==='email'?'My account email':'My configured WhatsApp number' }} · {{ $channel['mode'] }}</label>
        @endforeach
        <div class="d-flex flex-wrap align-items-end gap-2 mt-3">
            <label>Local hour · {{ $workspace->timezone }}<select name="hour" class="form-select">@foreach(range(0,23) as $hour)<option value="{{ $hour }}" @selected(($settings->hour??9)===$hour)>{{ sprintf('%02d:00',$hour) }}</option>@endforeach</select></label>
            <button name="action" value="alerts" class="btn btn-primary">Save preferences</button>
        </div>
    </form>
    @foreach($history ?? [] as $notification)
        <div class="small mt-2 border-top pt-2">{{ $notification->local_day }} · {{ $notification->channel==='email'?'Email':'WhatsApp' }} · {{ ucfirst($notification->state) }}</div>
    @endforeach
    {{ $history?->withQueryString()->links('pager') }}
</section>
@endsection
