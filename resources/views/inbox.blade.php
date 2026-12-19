@extends('layouts.workspace')
@section('title','Inbox')
@section('workspace')
@php
    $scope = $invoice ? ['invoice'=>$invoice->id] : [];
    $channels = ['all'=>'All channels','email'=>'Email','whatsapp'=>'WhatsApp'];
    $when = fn($date) => Illuminate\Support\Carbon::parse($date,'UTC')->tz($workspace->timezone)->format('j M Y · H:i');
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <div class="me-auto">
        <p class="eyebrow mb-2">{{ $unread }} UNREAD IN WORKSPACE · {{ $workspace->timezone }}</p>
        <h1 class="m-0 text-break">{{ $invoice ? 'Conversation · '.$invoice->number : 'Inbox' }}</h1>
    </div>
    @if($invoice)
        <a class="btn border" href="{{ route('inbox') }}">All replies</a>
        <a class="btn btn-primary" href="{{ route('recovery.invoice',$invoice->id) }}">Review or draft</a>
    @else
        <a class="btn border" href="{{ route('communications') }}">Outgoing reminders →</a>
    @endif
</div>
@if(!$invoice)
    <details class="panel p-3 mb-3" @if($errors->hasAny(['sender','body','subject'])) open @endif>
        <summary class="fw-semibold">Record a reply manually</summary>
        <form method="post" action="{{ route('inbox.store') }}" class="row g-3 mt-1">
            @csrf
            <input type="hidden" name="reference" value="{{ Str::uuid() }}">
            <label class="col-md-4">Channel
                <select name="channel" class="form-select"><option value="email">Email</option><option value="whatsapp" @selected(old('channel')==='whatsapp')>WhatsApp</option></select>
            </label>
            <label class="col-md-8">Sender email or international number
                <input class="form-control" required name="sender" maxlength="255" value="{{ old('sender') }}">
            </label>
            <label>Subject or invoice number (optional)<input class="form-control" name="subject" maxlength="255" value="{{ old('subject') }}"></label>
            <label>Reply text<textarea class="form-control" name="body" maxlength="4000" rows="3" required>{{ old('body') }}</textarea></label>
            <p class="small text-body-secondary mb-0">Paste only the new reply. Matched messages enter Recovery for review. STOP or unsubscribe requests block that sender on this channel.</p>
            <div><button class="btn btn-primary">Save reply</button></div>
        </form>
    </details>
@endif
<div class="d-flex gap-2 flex-wrap align-items-center justify-content-between mb-3">
    <nav aria-label="Inbox filters" class="d-flex flex-wrap gap-2">
        @foreach(['all'=>'All','unread'=>'Unread','unmatched'=>'Unmatched','blocked'=>'Opt-outs'] as $key=>$name)
            @continue($invoice && $key==='unmatched')
            <a class="btn {{ $filter===$key?'btn-primary':'border' }}" @if($filter===$key) aria-current="page" @endif href="{{ route('inbox',$scope+['channel'=>$channel,'filter'=>$key]) }}">{{ $name }}</a>
        @endforeach
    </nav>
    <form class="d-flex gap-2 align-items-center" method="get" action="{{ route('inbox') }}">
        @if($invoice)<input type="hidden" name="invoice" value="{{ $invoice->id }}">@endif
        <input type="hidden" name="filter" value="{{ $filter }}">
        <select class="form-select mt-0" name="channel" aria-label="Channel">
            @foreach($channels as $key=>$name)<option value="{{ $key }}" @selected($channel===$key)>{{ $name }}</option>@endforeach
        </select>
        <button class="btn border">Apply</button>
    </form>
</div>
@if($filter==='blocked')
    <section class="panel p-3 mb-3">
        <h2 class="h5">Blocked destinations across this workspace</h2>
        @forelse($blocks as $block)
            <div class="border-top py-2 text-break">{{ $channels[$block->channel] }} · {{ $block->recipient }} · {{ $block->reason }}</div>
        @empty
            <p class="mb-0">No opt-outs recorded yet.</p>
        @endforelse
        {{ $blocks->links('pagination::simple-bootstrap-5') }}
    </section>
@endif
@forelse($messages as $message)
    <article class="panel p-3 p-sm-4 mb-3 text-break {{ !$message->read_at?'border-primary':'' }}">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="badge {{ $message->channel==='whatsapp'?'text-bg-success':'text-bg-primary' }}">{{ $channels[$message->channel] }}</span>
            <strong>{{ $message->sender }}</strong>
            @if(!$message->read_at)<span class="small text-primary-emphasis">Unread</span>@endif
            <small class="ms-auto text-body-secondary">{{ $when($message->received_at) }}</small>
        </div>
        @if($message->subject)<h2 class="h6 mt-3">{{ $message->subject }}</h2>@endif
        <p dir="auto" class="my-3" style="white-space:pre-wrap">{{ $message->body }}</p>
        <div class="d-flex align-items-center flex-wrap gap-2 small mb-3">
            <strong>{{ App\Services\Inbox::LABELS[$message->category] }}</strong>
            <span class="text-body-secondary">{{ $message->source }} · {{ $message->match_reason }}</span>
            @if($message->blocked)<span class="badge text-bg-danger">Delivery blocked</span>@endif
        </div>
        @if($message->category==='paid')<p class="small text-warning-emphasis">Verify the receipt independently. This reply does not change the balance.</p>@endif
        @if($message->invoice_id)
            <div class="d-flex flex-wrap gap-3 align-items-center mb-2">
                <a href="{{ route('inbox',['invoice'=>$message->invoice_id]) }}">{{ $message->number }} conversation</a>
                <a href="{{ route('recovery.invoice',$message->invoice_id) }}">Recovery · {{ ucfirst($message->state) }} →</a>
            </div>
        @elseif(!$message->redacted_at && $message->category!=='opt_out')
            <form method="post" action="{{ route('inbox.update',$message->id) }}" class="d-flex align-items-end flex-wrap gap-2 mb-3" data-confirm="Have you verified this sender and invoice? Linking adds a recovery entry and locks invoice edits.">
                @csrf @method('PATCH')
                <label>Verified invoice number<input class="form-control" name="number" maxlength="50" required></label>
                <button class="btn btn-outline-primary" name="action" value="link">Link invoice</button>
            </form>
        @endif
        <div class="border-top pt-3 d-flex align-items-center flex-wrap gap-2">
            <form method="post" action="{{ route('inbox.update',$message->id) }}">
                @csrf @method('PATCH')
                <button class="btn border btn-sm" name="action" value="{{ $message->read_at?'unread':'read' }}">{{ $message->read_at?'Mark unread':'Mark read' }}</button>
            </form>
            @if(!$message->blocked)
                <form method="post" action="{{ route('inbox.update',$message->id) }}" data-confirm="Block this destination and cancel remaining reminders for this channel?">
                    @csrf @method('PATCH')
                    <button class="btn btn-outline-danger btn-sm" name="action" value="block">Record opt-out</button>
                </form>
                @if(!$message->redacted_at && (!$workspace->private_ai && config('services.openai.key')) && $message->source!=='OpenAI')
                    <form method="post" action="{{ route('inbox.classify',$message->id) }}" data-confirm="Send this reply text to OpenAI for one plan request? Check it for sensitive information first.">
                        @csrf<button class="btn btn-outline-primary btn-sm">Classify with AI</button>
                    </form>
                @endif
            @endif
        </div>
    </article>
@empty
    <div class="panel p-4"><h2 class="h5">No replies in this view</h2>Check another filter or record a reply from a customer.</div>
@endforelse
{{ $messages->links('pagination::simple-bootstrap-5') }}
@if($invoice)
    <h2 class="h5 mt-4">Outgoing reminders</h2>
    @forelse($outbound as $item)
        <article class="panel p-3 mb-2 text-break">
            <strong>{{ $channels[$item->channel] }} · {{ ucfirst($item->delivery_status ?? $item->status) }}</strong>
            <small>{{ $when($item->delivery_at ?? $item->updated_at) }}</small>
            <p class="mt-2 mb-0" dir="auto">{{ $item->body }}</p>
        </article>
    @empty
        <p>No reminders for this invoice in the selected channel.</p>
    @endforelse
    {{ $outbound->links('pagination::simple-bootstrap-5') }}
@endif
@endsection
