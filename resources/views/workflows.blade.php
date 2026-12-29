@extends('layouts.workspace')
@section('title','Workflows')
@section('workspace')
@php
    $signals=App\Services\WorkflowEngine::SIGNALS;
    $effects=App\Services\WorkflowEngine::EFFECTS;
    $format=fn($amount,$currency)=>App\Services\Ledger::format($amount,$currency,false);
    $planned=$rows->filter(fn($row)=>count($row['actions']));
@endphp
<div class="d-flex gap-3 align-items-center flex-wrap mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">AUTOMATION · {{ $workspace->timezone }}</p><h1 class="mb-0">Workflows</h1></div>
    <a class="btn border" href="{{ route('team.board',$workspace->id) }}">Team board →</a>
</div>
@if($rule)
<section class="panel p-4 mb-4 text-break">
    <p class="eyebrow">SIMULATION · NO CASE CHANGES</p>
    <h2 class="h4">{{ $rule->name }}</h2>
    <p>{{ $signals[$rule->signal] }} @if($rule->days) · {{ $rule->days }}+ days @endif · {{ $rule->currency }} @if($rule->minimum) ≥ {{ $format($rule->minimum,$rule->currency) }} @endif · {{ $effects[$rule->effect] }}</p>
    <strong>{{ $planned->count() }} {{ Str::plural('case',$planned->count()) }} would change · {{ $rows->count()-$planned->count() }} skipped</strong>
    @forelse($planned->concat($rows->reject(fn($row)=>count($row['actions'])))->take(100) as $row)
        <div class="d-flex gap-2 flex-wrap align-items-center border-top mt-2 pt-2">
            <a href="{{ route('team.board',[$workspace->id,'invoice'=>$row['id']]) }}">{{ $row['number'] }}</a>
            <span class="me-auto">{{ $rule->currency }} {{ $format($row['balance'],$rule->currency) }}</span>
            @foreach($row['actions'] as $action)<span class="text-success-emphasis">{{ $action }}</span>@endforeach
            <small>{{ $row['reason'] }}</small>
        </div>
    @empty
        <p class="mt-2">No open invoices match these conditions.</p>
    @endforelse
    @if($rows->count()>100)<small>Showing 100 matches with proposed actions first.</small>@endif
    <p class="small mt-3 mb-0">A live run checks current balances, promises and team workload again.</p>
</section>
@endif
<section class="panel p-4 mb-4">
    <h2 class="h5">{{ isset($rule->id)?'Create a separate workflow from these settings':'Build a workflow' }}</h2>
    <form method="post" action="{{ route('workflows.store') }}" class="row g-3">
        @csrf
        <label class="col-sm-6">Workflow name<input class="form-control" name="name" required maxlength="70" placeholder="Review overdue accounts" value="{{ old('name',$rule->name??'') }}"></label>
        <label class="col-sm-6">Trigger<select class="form-select" name="signal">
            @foreach($signals as $key=>$label)<option value="{{ $key }}" @selected(old('signal',$rule->signal??'')===$key)>{{ $label }}</option>@endforeach
        </select></label>
        <label class="col-sm-4">Days past due<input class="form-control" type="number" name="days" min="1" max="3650" required value="{{ old('days',($rule->days??0)?:7) }}"></label>
        <label class="col-sm-3">Currency<select class="form-select" name="currency">
            @foreach($currencies as $option)<option @selected(old('currency',$rule->currency??'')===$option)>{{ $option }}</option>@endforeach
        </select></label>
        <label class="col-sm-5">Minimum balance<input name="minimum" class="form-control" inputmode="decimal" placeholder="Any positive balance" value="{{ old('minimum',($rule->minimum??0)?$format($rule->minimum,$rule->currency):'') }}"></label>
        <small>Days count from the invoice or missed promise date. Disputes trigger immediately.</small>
        <label class="col-12">Then<select class="form-select" name="effect">
            @foreach($effects as $key=>$label)<option value="{{ $key }}" @selected(old('effect',$rule->effect??'')===$key)>{{ $label }}</option>@endforeach
        </select></label>
        <p class="small mb-0">Unassigned cases go to the agent with the fewest open invoices. Escalations alert leads on the team board. No customer messages are sent.</p>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="mode" value="simulate">Simulate</button><button class="btn border" name="mode" value="save">Save paused</button></div>
    </form>
</section>
<h2 class="h4">Saved workflows</h2>
<p class="small">Active rules run every 15 minutes when the Laravel scheduler is running. Up to 100 cases per rule per run.</p>
@forelse($rules as $item)
    <div class="panel p-3 mb-3 text-break">
        <strong>#{{ $item->id }} · {{ $item->name }}</strong>
        <span class="badge {{ $item->active?'text-bg-success':'text-bg-secondary' }}">{{ $item->active?'Active':'Paused' }}</span>
        <p>{{ $signals[$item->signal] }} @if($item->days) · {{ $item->days }}+ days @endif · {{ $item->currency }} @if($item->minimum) ≥ {{ $format($item->minimum,$item->currency) }} @endif → {{ $effects[$item->effect] }}</p>
        <p class="small">Last run · {{ $item->last_run_at ? $item->last_run_at.' UTC' : 'Never' }}</p>
        <form method="post" action="{{ route('workflows.change',$item->id) }}" class="d-flex gap-2 flex-wrap" data-confirm="Apply this action to the saved workflow? Live runs can update team cases.">
            @csrf
            <a class="btn border" href="{{ route('workflows',['preview'=>$item->id]) }}">Preview</a>
            <button class="btn btn-outline-primary" name="action" value="{{ $item->active?'pause':'activate' }}">{{ $item->active?'Pause':'Activate' }}</button>
            @if($item->active)<button class="btn btn-primary" name="action" value="run">Run now</button>@endif
        </form>
    </div>
@empty
    <div class="panel p-3">Save a paused workflow to review and activate it here.</div>
@endforelse
{{ $rules->withQueryString()->links('pager') }}
@if($history->total())
<section class="panel p-3 mt-4 text-break">
    <h2 class="h5">Recent actions</h2>
    @foreach($history as $entry)<div class="border-top py-2"><small>{{ $entry->created_at }} UTC · {{ $entry->number }}</small><div>{{ $entry->action }}</div></div>@endforeach
    {{ $history->withQueryString()->links('pager') }}
</section>
@endif
@endsection
