@extends('layouts.workspace')
@section('title','Cash plan')
@section('workspace')
@php
    $money=fn($amount)=>$amount===null?'—':(($amount<0?'−':'').App\Services\Regional::money(abs((int)$amount),$currency));
    $url=route('cash.save');
    $plan=route('cash.plan',['currency'=>$currency]);
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Finance · {{ $today }}</p><h1>Cash plan</h1></div>
    <a class="btn btn-primary" href="{{ route('scenarios',['currency'=>$currency]) }}">Scenarios &amp; alerts</a>
    <a class="btn border" href="{{ route('bank.insights') }}">Cash flow</a>
    <form method="get" action="{{ route('cash.plan') }}" class="d-flex gap-2">
        <select class="form-select" name="currency" aria-label="Planning currency">
            @foreach(App\Services\Regional::CURRENCIES as $code)<option @selected($code===$currency)>{{ $code }}</option>@endforeach
        </select>
        <button class="btn btn-primary">View</button>
    </form>
</div>
<div class="row g-3 mb-3">
    @foreach(['Current cash'=>$money($cash),'Lowest cash point'=>$money($low),'Week 5 closing'=>$money($weeks[4]['balance']),'Health score'=>$score===null?'—':$score.' / 100'] as $label=>$value)
        <div class="col-6 col-xl-3"><div class="panel p-3 h-100 text-break {{ $loop->first?'featured':'' }}"><div class="small mb-2">{{ $label }}</div><strong class="fs-5">{{ $value }}</strong></div></div>
    @endforeach
</div>
@if($alerts)
    <section class="alert alert-warning"><strong>Planning alerts</strong><ul class="mb-0 mt-1">@foreach($alerts as $alert)<li>{{ $alert }}</li>@endforeach</ul></section>
@endif
<details class="panel p-3 mb-3" @if(!$position) open @endif>
    <summary>Cash and reserve · {{ $currency }} @if($position) · Confirmed {{ $position->as_of }} · Reserve {{ $money($position->reserve) }} @endif</summary>
    <p class="small text-body-secondary mt-2">Enter today’s cash across accounts in this currency. Only bank movements dated after today will adjust this snapshot. Reconfirm after late imports.</p>
    <form action="{{ $url }}" method="post" class="row align-items-end g-2">
        @csrf<input type="hidden" name="currency" value="{{ $currency }}">
        <label class="col-md-4">Cash today<input class="form-control" name="balance" inputmode="decimal" required></label>
        <label class="col-md-4">Minimum reserve<input class="form-control" name="reserve" inputmode="decimal" required></label>
        <div class="col-md-4"><button class="btn btn-primary" name="action" value="position">Confirm balance</button></div>
    </form>
</details>
<section class="panel p-4 mb-3">
    <div class="d-flex align-items-center gap-2 flex-wrap mb-2"><h2 class="h5 me-auto mb-0">Five-week forecast · {{ $currency }}</h2>
        <span class="badge text-bg-light">{{ $trained?'Local regression':'Commitments only' }} · {{ $active }} active weeks</span>
    </div>
    <p class="small text-body-secondary">Each week includes the higher of planned and predicted spending per category. Cash movements are estimates. Payment promises are excluded.</p>
    <div class="table-responsive">
        <table class="table text-end text-nowrap small align-middle">
            <thead><tr><th class="text-start">Week ending</th><th>Inflow</th><th>Outflow</th><th>Of which planned</th><th>Closing cash</th></tr></thead>
            <tbody>
            @foreach($weeks as $week)
                <tr><td class="text-start">{{ $week['end'] }}</td>
                    @foreach(['income','expense','committed','balance'] as $key)
                        <td @class(['fw-bold'=>$key==='balance','text-danger'=>$key==='balance' && $position && $week['balance']<$position->reserve])>{{ $money($week[$key]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if(!$trained)<p class="small">Import at least four active weeks of bank data within the last eight weeks to enable predictions. Until then only entered expenses are shown.</p>@endif
    <details class="small">
        <summary>How the health score works</summary>
        <p class="mt-2">The planning score needs four active weeks and a cash balance confirmed within seven days. It measures reserve protection (45 points), inflow coverage (35) and budget adherence (20). Without budgets, the first two measures scale to 100.</p>
        @foreach($parts as $name=>$points)<span class="badge text-bg-light">{{ $name }} · {{ $points??'Excluded' }}</span> @endforeach
    </details>
</section>
<section class="panel p-4 mb-3" id="expenses">
    <h2 class="h5">Planned expenses</h2>
    <details @if($editing) open @endif>
        <summary class="mb-3">{{ $editing?'Edit or link expense':'Add expense' }}</summary>
        <form method="post" action="{{ $url }}" class="row g-2 mb-3 align-items-end">
            @csrf<input type="hidden" name="currency" value="{{ $currency }}">
            @if($editing)<input name="expense" type="hidden" value="{{ $editing->id }}">@endif
            <label class="col-md-6">Description<input class="form-control" name="label" value="{{ $editing?->label }}" required maxlength="120"></label>
            <label class="col-md-6">Category<select class="form-select" name="category">@foreach($categories as $category)<option @selected(($editing?->category??'Other')===$category)>{{ $category }}</option>@endforeach</select></label>
            <label class="col-md-4">Due date<input type="date" class="form-control" name="due_on" value="{{ $editing?->due_on??$today }}" required></label>
            <label class="col-md-4">Amount · {{ $currency }}<input name="amount" class="form-control" inputmode="decimal" value="{{ $editing?App\Services\Ledger::format($editing->amount,$currency,false):'' }}" required></label>
            <div class="col-md-4"><button class="btn btn-primary" name="action" value="expense">Save expense</button></div>
        </form>
        @if($editing)
            <form method="post" action="{{ $url }}" class="mb-3">
                @csrf<input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="expense" value="{{ $editing->id }}">
                @if($debits->isNotEmpty())
                    <label class="d-block mb-2">Posted debit · {{ $money($editing->amount) }}<select class="form-select" name="entry" required>
                        <option value="">Select a debit</option>
                        @foreach($debits as $debit)<option value="{{ $debit->id }}">{{ $debit->posted_on }} · {{ $debit->description }} · {{ $debit->account }} · {{ $debit->transaction_id }}</option>@endforeach
                    </select></label>
                    <label class="d-block mb-2"><input type="checkbox" name="confirm" value="1" required> Apply {{ $editing->category }} to this debit and close this plan</label>
                    <button class="btn btn-sm btn-outline-primary" name="action" value="link">Link debit</button>
                @else<p class="small">No unused debit matches this amount and currency.</p>@endif
            </form>
            <form action="{{ $url }}" method="post" class="d-flex gap-2 flex-wrap align-items-center">
                @csrf<input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="expense" value="{{ $editing->id }}">
                <label><input type="checkbox" name="confirm" value="1" required> Cancel this expense</label>
                <button name="action" value="cancel" class="btn btn-sm btn-outline-danger">Confirm cancellation</button>
                <a href="{{ $plan }}" class="btn border btn-sm">Close editor</a>
            </form>
        @endif
    </details>
    @forelse($expenses as $expense)
        <div class="d-flex gap-2 flex-wrap align-items-center text-break border-top py-2">
            <div class="me-auto">{{ $expense->label }}<div class="small text-body-secondary">{{ $expense->category }} · {{ $expense->due_on }} · {{ ucfirst($expense->state) }}</div></div>
            <strong>{{ $money($expense->amount) }}</strong>
            @if($expense->state==='planned')<a class="btn btn-sm border" href="{{ route('cash.plan',['currency'=>$currency,'edit'=>$expense->id]) }}#expenses">Manage</a>@endif
        </div>
    @empty<p class="small mb-0">Add upcoming bills and link them to posted debits when paid.</p>@endforelse
    {{ $expenses->withQueryString()->links('pager') }}
</section>
<section class="panel p-4">
    <h2 class="h5">Monthly budgets · {{ substr($month,0,7) }}</h2>
    <p class="small text-body-secondary">Set or replace a category limit for this month. Internal transfers are excluded.</p>
    <form method="post" action="{{ $url }}" class="row g-2 align-items-end mb-3">
        @csrf<input type="hidden" name="currency" value="{{ $currency }}">
        <label class="col-md-4">Category<select class="form-select" name="category">@foreach($categories as $category)<option>{{ $category }}</option>@endforeach</select></label>
        <label class="col-md-4">Limit · {{ $currency }}<input class="form-control" name="amount" inputmode="decimal" required></label>
        <div class="col-md-4"><button class="btn btn-primary" name="action" value="budget">Save budget</button></div>
    </form>
    @foreach($budgets as $budget)
        <div class="border-top py-3">
            <strong>{{ $budget->category }}</strong>
            <div class="small mb-2">Spent {{ $money($budget->spent) }} · Expected {{ $money($budget->expected) }} · Limit {{ $money($budget->amount) }}</div>
            <div class="progress"><div class="progress-bar {{ $budget->expected>$budget->amount?'bg-danger':'' }}" style="width:{{ min(100,100*$budget->expected/$budget->amount) }}%"></div></div>
            <details class="small mt-2"><summary>Remove limit</summary>
                <form method="post" action="{{ $url }}">@csrf<input type="hidden" name="currency" value="{{ $currency }}"><input name="category" type="hidden" value="{{ $budget->category }}">
                    <label><input name="confirm" type="checkbox" value="1" required> Remove this month’s limit</label>
                    <button class="btn btn-sm btn-outline-danger" name="action" value="remove">Remove</button>
                </form>
            </details>
        </div>
    @endforeach
</section>
@endsection
