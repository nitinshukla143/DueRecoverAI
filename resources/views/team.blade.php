@extends('layouts.app')
@section('title','Team')
@section('content')
@if(isset($teams))
<div class="mx-auto setup">
    <p class="eyebrow">COLLECTIONS</p>
    <h1>My teams</h1>
    @foreach($teams as $team)
        <a class="panel p-4 mb-3 d-block text-break" href="{{ route('team.board',$team->id) }}">{{ $team->name }} →</a>
    @endforeach
    {{ $teams->withQueryString()->links('pager') }}
    <form class="panel p-4 my-4" method="post" action="{{ route('team.join') }}">
        @csrf
        <h2 class="h5">Join a team</h2>
        <label class="w-100">Private invitation code<input class="form-control" type="password" name="invite" required maxlength="48" autocomplete="off"></label>
        <p class="small mt-2">Use the account matching the invited email. Codes expire after 48 hours.</p>
        <button class="btn btn-primary">Join team</button>
    </form>
    <a href="{{ route('dashboard') }}">My business</a>
</div>
@else
@php
    $id=$business->id;
    $owner=$business->role==='owner';
    $agents=$members->whereNotNull('user_id')->keyBy('user_id');
    $date=fn($time)=>Illuminate\Support\Carbon::parse($time,'UTC')->tz($business->timezone)->format('j M Y · H:i');
@endphp
<div class="d-flex gap-3 mb-4 align-items-center flex-wrap">
    <div class="me-auto text-break">
        <a href="{{ route('team') }}">My teams</a> / {{ $business->name }} · {{ ucfirst($business->role) }}
        <h1 class="mt-2">{{ $case ? 'Case '.$case->number : 'Team collections' }}</h1>
    </div>
    @if($case)<a class="btn border" href="{{ route('team.board',$id) }}">All cases</a>@endif
    @if($owner)<a class="btn border" href="{{ route('dashboard') }}">Overview</a>@endif
</div>
@if(!$case)
@if($lead && $stats->sum('waiting'))
    <a class="alert alert-warning d-block" href="{{ route('team.board',[$id,'filter'=>'escalated']) }}">Escalation alerts · {{ $stats->sum('waiting') }} awaiting review · {{ $stats->sum('late') }} past deadline →</a>
@endif
@if($owner)
    <a class="btn border mb-3" href="{{ route('workflows') }}">Manage workflows</a>
    @if(session('team_code'))
        <div class="alert alert-warning text-break">Share privately with the invited person. This code appears once and expires in 48 hours.
            <code class="d-block user-select-all">{{ session('team_code') }}</code></div>
    @endif
    <details class="panel p-3 mb-3">
        <summary class="fw-semibold">Roles &amp; permissions</summary>
        <p class="mt-2">Specialists use separate dashboards. They cannot manage collections, billing, other members or platform users.</p>
        @foreach(App\Services\WorkspaceAccess::PRESETS as $key=>$abilities)
            <p><strong>{{ ucfirst($key) }}</strong> · {{ collect(App\Services\WorkspaceAccess::PERMISSIONS)->only($abilities)->join(', ') }}</p>
        @endforeach
        @foreach($customRoles->concat([null]) as $role)
            <form method="post" action="{{ route('team.role',$id) }}" class="border-top py-3">
                @csrf
                @if($role)<input type="hidden" name="id" value="{{ $role->id }}">@endif
                <label class="mb-2">{{ $role?'Edit':'New' }} custom role<input class="form-control" name="name" required maxlength="40" value="{{ $role?->name }}"></label>
                <div class="row g-2 mb-3">
                    @foreach(App\Services\WorkspaceAccess::PERMISSIONS as $value=>$label)
                        <label class="col-md-6"><input type="checkbox" name="permissions[]" value="{{ $value }}" @checked($role && in_array($value,json_decode($role->permissions,true),true))> {{ $label }}</label>
                    @endforeach
                </div>
                <button class="btn btn-primary" name="action" value="save">{{ $role?'Update access for all members':'Create role' }}</button>
                @if($role)<button class="btn btn-outline-danger" name="action" value="delete">Delete unused role</button>@endif
            </form>
        @endforeach
    </details>
    <details class="panel p-3 mb-4" @if($errors->any() || request()->has("members_page")) open @endif>
        <summary class="fw-semibold">Manage members · {{ $agents->count() }} active</summary>
        <p class="mt-3">Managers can view all cases, assign work, review escalations and read the audit log. Agents see only assigned cases and their history.</p>
        <form method="post" action="{{ route('team.member',$id) }}" class="d-flex flex-wrap align-items-end gap-2 mb-4">
            @csrf
            <label>Email<input class="form-control" type="email" name="email" required></label>
            <label>Role<select class="form-select" name="role">@foreach($roles as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            <button class="btn btn-primary" name="action" value="invite">Create invitation</button>
        </form>
        @foreach($memberRows as $member)
            <form method="post" class="d-flex flex-wrap align-items-center gap-2 py-2 border-top" action="{{ route('team.member',$id) }}" data-confirm="Apply this membership change? Removing a member releases their assignments.">
                @csrf
                <input type="hidden" name="member" value="{{ $member->id }}">
                <span class="me-auto text-break">{{ $member->email }}</span>
                @if($member->user_id)
                    <select class="form-select w-auto" aria-label="Member role" name="role">@foreach($roles as $value=>$label)<option value="{{ $value }}" @selected($member->role===$value)>{{ $label }}</option>@endforeach</select>
                    <button class="btn border" name="action" value="role">Save role</button>
                @else
                    <small>{{ $roles[$member->role] }} · {{ $member->expires_at<=now()->toDateTimeString()?'Expired':'Pending' }}</small>
                @endif
                <button class="btn btn-outline-danger" name="action" value="remove">Remove</button>
            </form>
        @endforeach
        {{ $memberRows->withQueryString()->links('pager') }}
    </details>
@endif
<div class="row g-3 mb-4">
    @foreach(['invoices'=>'Invoices','waiting'=>'Awaiting review','late'=>'Past review deadline','reviewing'=>'In review','resolved'=>'Resolved escalations'] as $field=>$title)
        <div class="col-6 col-lg"><div class="panel p-3 h-100"><small>{{ $title }}</small><div class="fs-3 fw-bold {{ $field==='late' && $stats->sum($field)?'text-danger':'' }}">{{ $stats->sum($field) }}</div></div></div>
    @endforeach
</div>
@if($lead)
<section class="panel p-3 mb-4">
    <h2 class="h5">Current workload</h2>
    @foreach($stats as $row)
        <div class="d-flex gap-3 flex-wrap py-2 border-top">
            <strong class="text-break me-auto">{{ $agents->get($row->agent_id)?->email ?? 'Unassigned' }}</strong>
            <span>{{ $row->invoices }} invoices</span><span>{{ $row->waiting }} waiting</span><span>{{ $row->reviewing }} in review</span><span>{{ $row->resolved }} resolved</span>
        </div>
    @endforeach
</section>
@endif
<nav class="nav nav-pills mb-3">
    @foreach(['all'=>'All cases','mine'=>'Mine','unassigned'=>'Unassigned','escalated'=>'Escalated','reviewing'=>'In review','resolved'=>'Resolved'] as $key=>$title)
        @continue(($owner && $key==='mine')||(!$lead && in_array($key,['mine','unassigned'])))
        <a class="nav-link {{ $key===$filter?'active':'' }}" href="{{ route('team.board',[$id,'filter'=>$key]) }}">{{ $title }}</a>
    @endforeach
</nav>
@endif
@forelse($cases as $bill)
    <section class="panel p-3 mb-3 text-break">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="me-auto"><strong>{{ $bill->number }} · {{ $bill->name }}</strong>
                <div class="small">Due {{ $bill->due_on }} · {{ $lead?($agents->get($bill->agent_id)?->email ?? 'Unassigned'):'Assigned to me' }}</div>
            </div>
            <strong>{{ $bill->currency }} {{ App\Services\Ledger::format($bill->balance,$bill->currency) }}</strong>
            <span class="badge {{ $bill->review_by?'text-bg-warning':'text-bg-secondary' }}">{{ $bill->balance==0 && (!$bill->stage || $bill->stage==='open') ? 'Paid' : ucfirst($bill->stage ?? 'open') }}</span>
            @if($bill->review_by)<small>{{ $bill->review_by<now()->toDateTimeString()?'Overdue':'Review by' }} {{ $date($bill->review_by) }} {{ $business->timezone }}</small>@endif
            @unless($case)<a class="btn btn-outline-primary" href="{{ route('team.board',[$id,'invoice'=>$bill->id]) }}">Open case</a>@endunless
            @if($case && $owner)<a href="{{ route('invoices.show',$bill->id) }}">Invoice</a>@endif
        </div>
        @if($case)
            @php($url=route('team.change',[$id,$bill->id]))
            @if($lead)
                <form method="post" action="{{ $url }}" class="d-flex flex-wrap gap-2 align-items-end my-4">
                    @csrf
                    <label class="w-100">Assigned member<select class="form-select" name="agent"><option value="">Unassigned</option>
                        @foreach($agents->whereIn('role',['manager','agent']) as $agent)<option value="{{ $agent->user_id }}" @selected($bill->agent_id===$agent->user_id)>{{ $agent->email }}</option>@endforeach
                    </select></label>
                    <button class="btn border" name="action" value="assign">Save assignment</button>
                    @if($bill->stage==='escalated')<button class="btn btn-primary" name="action" value="acknowledge">Start review</button>@endif
                </form>
            @endif
            <form method="post" action="{{ $url }}" class="mt-4">
                @csrf
                <label class="w-100">Internal note or reason<textarea class="form-control" rows="3" name="note" required maxlength="1500"></textarea></label>
                <p class="small">Visible to team leads and current or future assignees. Escalations request review within 24 hours. Customer reminders continue under existing rules.</p>
                <button class="btn btn-primary" name="action" value="note">Add note</button>
                @if(!$bill->stage || $bill->stage==='resolved')<button class="btn btn-outline-danger" name="action" value="escalate">Escalate</button>@endif
                @if($lead && $bill->stage==='reviewing')<button class="btn btn-success" name="action" value="resolve">Resolve escalation</button>@endif
            </form>
        @endif
    </section>
@empty
    <p class="panel p-4">No cases in this view.</p>
@endforelse
@unless($case){{ $cases->withQueryString()->links('pager') }}@endunless
@if($history)
    <section class="panel p-4 mt-4 text-break">
        <h2 class="h5">{{ $case?'Case history':'Team audit log' }} · {{ $business->timezone }}</h2>
        @forelse($history as $event)
            <div class="border-top py-3">
                <small>{{ $date($event->created_at) }} · {{ $event->actor }} {{ $event->number }}</small>
                <div class="fw-semibold">{{ $event->action }}</div>
                @if($event->note)<div style="white-space:pre-wrap">{{ $event->note }}</div>@endif
            </div>
        @empty
            <p>No activity yet.</p>
        @endforelse
        {{ $history->withQueryString()->links('pager') }}
    </section>
@endif
@endif
@endsection
