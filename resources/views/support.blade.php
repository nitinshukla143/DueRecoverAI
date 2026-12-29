@extends($staff?'layouts.app':'layouts.workspace')
@section('title',$staff?'Support desk':'Support')
@section($staff?'content':'workspace')
@php($base=$staff?'admin.support':'support')
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-1">{{ $staff?'SUPER ADMIN':'WORKSPACE HELP' }}</p>
        <h1>{{ $staff?'Support desk':'Support' }}</h1>
    </div>
    @if($staff)<a class="btn border" href="{{ route('admin') }}">Platform overview</a>
    @else<a class="btn btn-primary" href="#new-ticket">New ticket</a>@endif
    <a class="btn border" href="{{ route('help') }}">Help center</a>
</div>
@if($staff)
    <div class="row g-3 mb-4">
        @foreach(['First replies on time'=>$metrics->answered?round(100*$metrics->timely/$metrics->answered,1).'% of '.$metrics->answered:'No replies','Resolutions on time'=>$metrics->resolved?round(100*$metrics->on_time/$metrics->resolved,1).'% of '.$metrics->resolved:'No resolutions','Satisfaction'=>$metrics->ratings?round($metrics->average,1).' / 5 · '.$metrics->ratings.' ratings':'No ratings'] as $label=>$value)
            <div class="col-md-4"><div class="panel p-3 h-100"><span class="small">{{ $label }}</span><strong class="d-block fs-5">{{ $value }}</strong></div></div>
        @endforeach
    </div>
@else
    <section class="panel p-4 mb-4">
        <h2 class="h5">Find a quick answer</h2>
        <form method="get" action="{{ route('help') }}" class="d-flex flex-wrap gap-2">
            <input class="form-control flex-grow-1 w-auto" type="search" name="q" maxlength="100" placeholder="Try “partial payment”" aria-label="Help keywords">
            <button class="btn btn-outline-primary">Search articles</button>
        </form>
        @if(!$workspace->private_ai && config('services.openai.key'))
            <details class="mt-3"><summary>Ask AI to find a relevant article</summary>
                <form action="{{ route('support.assist') }}" method="post" class="vstack gap-2 mt-3">@csrf
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
                    <label>General question<input name="question" class="form-control" maxlength="400" required></label>
                    <label class="small"><input type="checkbox" name="consent" value="1" required> Send this question and help titles to OpenAI. One attempt counts toward my limit. I have removed private details.</label>
                    <button class="btn btn-outline-primary align-self-start">Find an article</button>
                </form>
            </details>
        @endif
        @if(session('support_match.workspace')===$workspace->id)
            <div class="alert alert-info mt-3 mb-0">
                @if($match=session('support_match.article'))
                    <strong>{{ $match['title'] }}</strong><p class="mb-0">{{ $match['answer'] }}</p>
                @else
                    No matching article found. Open a ticket below.
                @endif
            </div>
        @endif
    </section>
@endif
<section class="panel p-4 mb-4">
    <h2 class="h5">{{ $staff?'All workspace tickets':'Your workspace tickets' }}</h2>
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Ticket status">
        @foreach(['all'=>'All','open'=>'Needs support','waiting'=>'Waiting for owner','resolved'=>'Resolved','overdue'=>'Overdue'] as $key=>$label)
            <a class="btn btn-sm {{ $filter===$key?'btn-primary':'btn-outline-secondary' }}" href="{{ route($base,['status'=>$key]) }}">{{ $label }} @if($key!=='all') · {{ $counts[$key]??0 }} @endif</a>
        @endforeach
    </nav>
    @forelse($tickets as $ticket)
        <div class="d-flex flex-wrap gap-2 border-top py-3 align-items-center">
            <div class="me-auto text-break">
                <a class="fw-bold" href="{{ route($base.'.show',$ticket->id) }}">#{{ $ticket->id }} {{ $ticket->subject }}</a>
                <div class="small text-body-secondary">@if($staff) Workspace #{{ $ticket->workspace_id }} · @endif{{ $categories[$ticket->category] }} · {{ ucfirst($ticket->priority) }} · {{ ucfirst($ticket->status) }}</div>
            </div>
            @if($ticket->resolved_at)
                <span>{{ $ticket->rating?$ticket->rating.' / 5':'Resolved' }}</span>
            @else
                @php($due=$ticket->first_reply_at?$ticket->resolve_due:$ticket->reply_due)
                <small @class(['text-danger fw-semibold'=>$due<now()->toDateTimeString()])>{{ $ticket->first_reply_at?'Resolution':'First reply' }} due {{ $due }} UTC</small>
            @endif
        </div>
    @empty
        <p class="mb-0 text-body-secondary">No tickets in this view.</p>
    @endforelse
    {{ $tickets->withQueryString()->links('pager') }}
</section>
@if(!$staff)
<section class="panel p-4" id="new-ticket">
    <h2 class="h4">New ticket</h2>
    <p>Describe the issue without customer details, credentials or payment links. Your workspace owner and platform support can read this thread.</p>
    <form method="post" action="{{ route('support.store') }}" class="row g-3">@csrf
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        <label>Subject<input name="subject" class="form-control" required maxlength="120" value="{{ old('subject') }}"></label>
        <label class="col-md-6">Topic<select name="category" class="form-select">@foreach($categories as $key=>$label)<option value="{{ $key }}" @selected(old('category')===$key)>{{ $label }}</option>@endforeach</select></label>
        <label class="col-md-6">Priority<select name="priority" class="form-select"><option value="normal">Normal · 24h reply target</option><option value="urgent" @selected(old('priority')==='urgent')>Urgent · 4h reply target</option></select></label>
        <label>What happened?<textarea name="body" required maxlength="3000" rows="4" class="form-control"></textarea></label>
        <div><button class="btn btn-primary">Create ticket</button></div>
    </form>
</section>
@endif
@endsection
