@extends($staff?'layouts.app':'layouts.workspace')
@section('title','Support ticket')
@section($staff?'content':'workspace')
@php($base=$staff?'admin.support':'support')
<a href="{{ route($base) }}">← All tickets</a>
<h1 class="h3 mt-3 text-break">#{{ $item->id }} {{ $item->subject }}</h1>
<p>@if($staff)Workspace #{{ $item->workspace_id }} · @endif{{ ucfirst($item->priority) }} · {{ ucfirst($item->status) }}</p>
<div class="row g-3 mb-4">
    @foreach(['First reply'=>[$item->reply_due,$item->first_reply_at],'Resolution'=>[$item->resolve_due,$item->resolved_at]] as $label=>[$target,$actual])
        <div class="col-md-6">
            <div class="panel p-3 h-100">
                <strong>{{ $label }}</strong>
                <p class="small mb-1">Target {{ $target }} UTC</p>
                @if($actual)
                    <span>{{ $actual<=$target?'On time':'Late' }} · {{ $actual }} UTC</span>
                @elseif($target<now()->toDateTimeString())
                    <span class="text-danger">Overdue</span>
                @else
                    <span>Pending</span>
                @endif
            </div>
        </div>
    @endforeach
</div>
@if(!$item->rating)
    @if($item->status!=='resolved'||!$staff)
        <section class="panel p-4 mb-4">
            @if($item->status==='resolved')
                <h2 class="h5">How helpful was the response?</h2>
                <form class="d-flex flex-wrap gap-2 align-items-end mb-4" method="post" action="{{ route($base.'.reply',$item->id) }}">@csrf
                    <label>Rating · finalizes this ticket<select name="rating" class="form-select" required><option value="">Choose</option>@foreach([1,2,3,4,5] as $star)<option value="{{ $star }}">{{ $star }} / 5</option>@endforeach</select></label>
                    <button class="btn btn-primary" name="action" value="rate">Submit rating</button>
                </form>
            @endif
            <form method="post" action="{{ route($base.'.reply',$item->id) }}">@csrf
                <label class="w-100">{{ $item->status==='resolved'?'Still need help? Describe what remains.':'Reply to this thread' }}
                    <textarea class="form-control mt-2" rows="3" required maxlength="3000" name="body"></textarea>
                </label>
                <p class="small text-body-secondary">Leave out customer details, secrets and private links.</p>
                <button class="btn btn-primary" name="action" value="{{ $item->status==='resolved'?'reopen':'reply' }}">{{ $item->status==='resolved'?'Reopen ticket':'Post reply' }}</button>
                @if($staff)<button class="btn btn-outline-primary" name="action" value="resolve">Reply and resolve</button>@endif
            </form>
        </section>
    @endif
@else
    <p class="alert alert-success">Ticket closed · Satisfaction {{ $item->rating }} / 5</p>
@endif
<h2 class="h5">Conversation · newest first</h2>
@foreach($messages as $message)
    <article class="panel p-4 mb-3">
        <strong>{{ $message->staff?'Platform support':'Workspace owner' }}</strong>
        <small class="text-body-secondary"> · {{ $message->created_at }} UTC · {{ ucfirst($message->action) }}</small>
        <div class="text-break mt-2" style="white-space:pre-wrap">{{ $message->body }}</div>
    </article>
@endforeach
{{ $messages->withQueryString()->links('pager') }}
@endsection
