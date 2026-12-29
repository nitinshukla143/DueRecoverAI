@extends('layouts.workspace')
@section('title','Virtual CFO')
@section('workspace')
@php
    $money=fn($n)=>$n===null?'—':(($n<0?'−':'').App\Services\Regional::money(abs((int)$n),$currency));
    $metrics=App\Services\VirtualCfo::METRICS;
    $current=$data['current'];
    $url=route('cfo.run');
@endphp
<div class="d-flex align-items-center flex-wrap gap-2 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">{{ $workspace->name }} · {{ $today }}</p><h1>Virtual CFO</h1></div>
    <form method="get" action="{{ route('cfo') }}" class="d-flex gap-2">
        <select name="currency" class="form-select" aria-label="Reporting currency">
            @foreach(App\Services\Regional::CURRENCIES as $code)<option @selected($code===$currency)>{{ $code }}</option>@endforeach
        </select><button class="btn border">View</button>
    </form>
    <a href="#reports" class="btn btn-primary">Executive reports</a>
</div>
<div class="row g-3 mb-3">
    @foreach(['Cash profit · '.$currency=>$money($current['profit']),'Cash margin'=>$current['margin']===null?'—':$current['margin'].'%','Cash runway'=>$data['runway'],'Health score'=>$data['score']===null?'—':$data['score'].' / 100'] as $label=>$value)
        <div class="col-6 col-xl-3"><div class="panel p-3 h-100 text-break {{ $loop->first?'featured':'' }}"><div class="small mb-2">{{ $label }}</div><strong class="fs-5">{{ $value }}</strong></div></div>
    @endforeach
</div>
<section class="panel p-4 mb-3">
    <div class="d-flex gap-2 align-items-center flex-wrap mb-2"><h2 class="h5 mb-0 me-auto">CFO priorities</h2><a class="small" href="{{ route('scenarios',['currency'=>$currency]) }}">Try a scenario →</a></div>
    <ul class="small ps-3 mb-2">@foreach($data['actions'] as $action)<li class="mb-1">{{ $action }}</li>@endforeach</ul>
    @if($brief)
        <div class="alert alert-info mb-0"><strong>AI draft · Review before use</strong><p class="mb-1">{{ $brief['summary'] }}</p>{{ $brief['priority'] }}</div>
    @elseif($online)
        <form method="post" action="{{ $url }}" class="small border-top pt-2">
            @csrf<input type="hidden" name="currency" value="{{ $currency }}">
            <label><input type="checkbox" name="consent" value="1" required> Send aggregate cash metrics, runway and at-risk goal count to OpenAI for one draft.</label>
            <button class="btn btn-sm border" name="action" value="brief">Draft commentary</button>
        </form>
    @endif
</section>
<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <section class="panel p-4 h-100">
            <h2 class="h5">Profitability · {{ $currency }}</h2>
            <p class="small text-body-secondary">30 days from {{ $data['from'] }} vs the prior 30 days</p>
            <div class="table-responsive"><table class="table small text-end">
                <thead><tr><th class="text-start">Cash basis</th><th>Current</th><th>Prior</th></tr></thead>
                <tbody>@foreach(['sales'=>'Sales','cost'=>'Expenses','profit'=>'Cash profit','excluded'=>'Other credits'] as $key=>$name)
                    <tr><th class="text-start">{{ $name }}</th><td>{{ $money($current[$key]) }}</td><td>{{ $money($data['previous'][$key]) }}</td></tr>
                @endforeach</tbody>
            </table></div>
            <p class="small text-body-secondary">Sales credits less posted debits. Transfers and other credits are excluded. Review categories before interpreting results.</p>
            @foreach($current['breakdown'] as $label=>$amount)
                <div class="small d-flex justify-content-between"><span>{{ $label }}</span><strong>{{ $money($amount) }}</strong></div>
                <div class="progress mb-2"><div class="progress-bar" style="width:{{ 100*$amount/$current['cost'] }}%"></div></div>
            @endforeach
            <a class="small" href="{{ route('bank.insights') }}">Review bank categories →</a>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel p-4 h-100">
            <h2 class="h5">Runway forecast</h2>
            <p class="small text-body-secondary">Current cash {{ $money($data['cash']) }} · Average weekly burn {{ $money($data['burn']) }}</p>
            <div class="table-responsive"><table class="table small text-end">
                <thead><tr><th class="text-start">Week ending</th><th>Net</th><th>Closing</th></tr></thead>
                <tbody>@foreach($data['weeks'] as $week)
                    <tr><td class="text-start">{{ $week['end'] }}</td><td>{{ $money($week['income']-$week['expense']) }}</td><td @class(['text-danger'=>$week['balance']!==null && $week['balance']<=0])>{{ $money($week['balance']) }}</td></tr>
                @endforeach</tbody>
            </table></div>
            <p class="small text-body-secondary">Runway shows the first projected week ending at zero or below. Negative burn means net inflow. With limited history only commitments are shown.</p>
            <a class="small" href="{{ route('cash.plan',['currency'=>$currency]) }}">Review cash plan →</a>
        </section>
    </div>
</div>
<section class="panel p-4 mb-3">
    <h2 class="h5">Financial goals · {{ $currency }}</h2>
    <p class="small text-body-secondary">Progress uses posted activity within each goal period. Pace extends the daily average to the deadline. For expense ceilings the bar shows the share used.</p>
    @foreach($data['goals'] as $goal)
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center"><strong class="me-auto">{{ $goal['label'] }}</strong>
                <span class="badge {{ in_array($goal['status'],['At risk','Over limit','Missed'])?'text-bg-warning':'text-bg-light' }}">{{ $goal['status'] }}</span></div>
            <div class="small my-2">{{ $metrics[$goal['metric']] }} · {{ $goal['start'] }} – {{ $goal['deadline'] }} · {{ $money($goal['value']) }} of {{ $money($goal['target']) }} ({{ $goal['progress'] }}%) · Pace {{ $money($goal['pace']) }}</div>
            <div class="progress"><div class="progress-bar" style="width:{{ max(0,min(100,$goal['progress'])) }}%"></div></div>
            <details class="small mt-2"><summary>Archive goal</summary>
                <form method="post" action="{{ $url }}">@csrf<input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="goal" value="{{ $goal['id'] }}">
                    <label><input type="checkbox" name="confirm" value="1" required> Remove from active goals</label>
                    <button class="btn btn-sm border" name="action" value="archive">Archive</button>
                </form>
            </details>
        </article>
    @endforeach
    <details @if(!$data['goals']) open @endif><summary>Add a goal</summary>
        <form method="post" action="{{ $url }}" class="row g-2 align-items-end mt-2">
            @csrf<input type="hidden" name="currency" value="{{ $currency }}">
            <label class="col-md-5">Goal name<input class="form-control" name="label" required maxlength="100"></label>
            <label class="col-md-4">Metric<select class="form-select" name="metric">@foreach($metrics as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
            <label class="col-md-3">Target<input class="form-control" name="target" inputmode="decimal" required></label>
            <label class="col-md-4">From<input type="date" class="form-control" name="starts_on" value="{{ $data['from'] }}" required></label>
            <label class="col-md-4">Through<input type="date" class="form-control" name="deadline" required></label>
            <div class="col-md-4"><button class="btn btn-primary" name="action" value="goal">Create goal</button></div>
        </form>
    </details>
</section>
<section id="reports" class="panel p-4">
    <h2 class="h5">Executive reports</h2>
    <p class="small">Save private snapshots here for {{ $currency }}. Each report covers the last 30 days and the next five weeks. One manual snapshot per day. Reports stay in this workspace.</p>
    <form method="post" action="{{ $url }}" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        @csrf<input type="hidden" name="currency" value="{{ $currency }}">
        <label>Schedule<select name="frequency" class="form-select">
            @foreach(['off'=>'Off','weekly'=>'Every Monday','monthly'=>'First of each month'] as $key=>$name)<option value="{{ $key }}" @selected($schedule?->frequency===$key)>{{ $name }}</option>@endforeach
        </select></label>
        <label>Hour · {{ $workspace->timezone }}<select name="hour" class="form-select">@foreach(range(0,23) as $hour)<option value="{{ $hour }}" @selected(($schedule?->hour??9)===$hour)>{{ sprintf('%02d:00',$hour) }}</option>@endforeach</select></label>
        <button class="btn border" name="action" value="schedule">Save schedule</button>
        <button class="btn btn-primary" name="action" value="generate">Save snapshot</button>
    </form>
    @foreach($reports as $report)
        <div class="d-flex align-items-center gap-2 flex-wrap py-2 border-top"><span class="me-auto">{{ $report->local_day }} · {{ ucfirst($report->frequency) }}</span>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('cfo.download',$report->id) }}">Download PDF</a>
        </div>
    @endforeach
    {{ $reports->withQueryString()->links('pager') }}
</section>
@endsection
