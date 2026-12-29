@extends('layouts.workspace')
@section('title','Financial Command Center')
@section('workspace')
@php
    $money=fn($n)=>($n<0?'−':'').App\Services\Regional::money(abs($n),$currency);
    $url=route('command.run',['currency'=>$currency]);
@endphp
<header class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">{{ $workspace->name }} · {{ $today }}</p><h1>Financial Command Center</h1></div>
    <form class="d-flex gap-2" action="{{ route('command') }}">
        <select class="form-select" aria-label="Currency" name="currency">@foreach(App\Services\Regional::CURRENCIES as $code)<option @selected($code===$currency)>{{ $code }}</option>@endforeach</select>
        <button class="btn border">View</button>
    </form>
</header>
<div class="row g-3 mb-3">
    @foreach(['Cash profit · 30 days'=>$money($cash['current']['profit']),'Runway estimate'=>$cash['runway'],'Outstanding'=>$money($metrics['Outstanding']),'Overdue'=>$money($metrics['Overdue'])] as $label=>$value)
        <div class="col-6 col-xl-3"><div class="panel p-3 h-100 text-break {{ $loop->first?'featured':'' }}"><div class="small mb-2">{{ $label }}</div><strong class="fs-5">{{ $value }}</strong></div></div>
    @endforeach
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-6"><section class="panel p-4 h-100">
        <p class="eyebrow">Operating activity · {{ $currency }}</p>
        <h2 class="h5">What changed?</h2>
        <p class="small">Last 30 days against the prior 30. Flags sales drops and spending increases of 25% or more from a positive baseline.</p>
        @forelse($signals as $signal)<div class="alert alert-warning py-2">{{ $signal }}</div>
        @empty<p>No threshold crossings detected.</p>@endforelse
        @foreach(['sales'=>'Sales receipts','cost'=>'Operating expenses'] as $field=>$label)
            <div class="border-top py-2"><strong>{{ $label }}</strong><div class="small">Prior {{ $money($cash['previous'][$field]) }} → Current {{ $money($cash['current'][$field]) }}</div></div>
        @endforeach
        <a href="{{ route('cfo',compact('currency')) }}">Review cash and goals →</a>
    </section></div>
    <div class="col-xl-6"><section class="panel p-4 h-100 text-break">
        <p class="eyebrow">Decision support</p><h2 class="h5">Recommended next steps</h2>
        @foreach(array_slice($recommendations,0,3) as $item)
            <form method="post" action="{{ $url }}" class="border-top py-2 d-flex align-items-center gap-2">@csrf
                <span class="small me-auto">{{ $item }}</span><input type="hidden" name="title" value="{{ $item }}"><input type="hidden" name="due_on" value="{{ $today }}">
                <button class="btn btn-outline-primary btn-sm flex-shrink-0" name="action" value="add">Track today</button>
            </form>
        @endforeach
        <a href="{{ route('copilot') }}">Open financial copilot →</a>
    </section></div>
</div>
@include('finance-monitor')
<section class="panel p-4 mb-3 text-break">

    <h2 class="h5">Financial chat</h2>
    <p class="small">Follow up with “Why?” or “What next?” Answers use {{ $currency }} data at the time of asking. The last five exchanges stay in this session.</p>
    <form method="post" action="{{ $url }}">@csrf
        <div class="d-flex gap-2"><input class="form-control" name="question" required maxlength="300" aria-label="Financial question" placeholder="How much is overdue?" list="examples"><button class="btn btn-primary flex-shrink-0" name="action" value="ask">Ask</button></div>
        <datalist id="examples">@foreach(App\Services\CommandCenter::QUESTIONS as $example)<option value="{{ $example }}"></option>@endforeach</datalist>
        <p class="small my-2">Try “How profitable are we?” or “What looks unusual?”</p>
        @if($online)
            <label class="small"><input type="checkbox" name="consent" value="1"> Allow OpenAI to interpret this question using one AI request (recognized follow-ups stay local). Omit private details.</label>
            <button class="btn btn-outline-primary btn-sm" name="action" value="interpret">Ask with AI</button>
        @endif
    </form>
    @foreach($history as $exchange)
        <div class="border-top py-2"><strong>{{ $exchange['question'] }}</strong> <small>{{ $exchange['today'] }}</small><div>{{ $exchange['answer'] }}</div></div>
    @endforeach
    @if($history)<form method="post" action="{{ $url }}">@csrf<button class="btn btn-sm border" name="action" value="clear">Clear chat</button></form>@endif
</section>
<section class="panel p-4">
    <h2 class="h5">Executive actions</h2>
    <form class="row g-2 mb-3" method="post" action="{{ $url }}">@csrf
        <div class="col-md"><input class="form-control" name="title" required maxlength="255" aria-label="Action title" placeholder="What needs review?"></div>
        <div class="col-md-auto"><input class="form-control" type="date" name="due_on" aria-label="Due date" min="{{ $today }}" value="{{ $today }}" required></div>
        <div class="col-md-auto"><button class="btn btn-primary" name="action" value="add">Add action</button></div>
    </form>
    @forelse($tasks as $task)
        <form class="d-flex gap-2 border-top py-3 align-items-center" method="post" action="{{ $url }}">@csrf
            <input name="task" value="{{ $task->id }}" type="hidden">
            <div class="me-auto text-break">{{ $task->title }}<div class="small {{ !$task->completed_at && $task->due_on<$today?'text-danger':'' }}">{{ $task->completed_at?'Completed':($task->due_on<$today?'Overdue':'Open') }} · Due {{ $task->due_on }}</div></div>
            <button class="btn btn-sm border" name="action" value="{{ $task->completed_at?'reopen':'complete' }}">{{ $task->completed_at?'Reopen':'Complete' }}</button>
        </form>
    @empty<p class="small mb-0">Track a recommendation above or add your own action.</p>@endforelse
    {{ $tasks->withQueryString()->links('pager') }}
</section>
@endsection
