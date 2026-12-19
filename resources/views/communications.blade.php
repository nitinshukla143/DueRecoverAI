@extends('layouts.workspace')
@section('title','Communications')
@section('workspace')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <h1>Communications</h1>
    <a class="btn btn-outline-primary ms-auto" href="{{ route('inbox') }}">Inbox</a>
    <a class="btn border" href="{{ route('voice') }}">{{ __('Voice agent') }}</a>
    <a class="btn btn-primary"   href="{{ route('recovery') }}">Review drafts →</a>
</div>
<p class="text-body-secondary">Upcoming reminders appear first. Accepted means the provider took the message. Delivery and read badges appear only after a provider update.</p>
@forelse($history as $delivery)
    <article class="panel p-4 mb-3 text-break">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="fw-semibold me-auto" href="{{ route('recovery.invoice',$delivery->invoice_id) }}">{{ $delivery->number }} · {{ $delivery->channel==='email'?'Email':'WhatsApp' }} · #{{ $delivery->step }}</a>
            @if(!$delivery->live)<span class="small text-body-secondary">Simulation</span>@endif
            <span class="badge rounded-pill {{ match($delivery->status) { 'scheduled'=>'text-bg-primary','accepted'=>'text-bg-success','unknown','failed'=>'text-bg-danger',default=>'text-bg-light' } }}">{{ ucfirst($delivery->status) }}</span>
        </div>
        @if($delivery->delivery_status)
            <div class="mt-2"><span class="badge {{ $delivery->delivery_status==='failed' ? 'text-bg-danger':'text-bg-success' }}">{{ ucfirst($delivery->delivery_status) }}</span> <small>{{ $delivery->delivery_at }} UTC</small></div>
        @endif
        <p class="my-2">{{ $delivery->recipient }}</p>
        <a href="{{ route('inbox',['invoice'=>$delivery->invoice_id]) }}">Invoice conversation</a>
        <div class="small text-body-secondary">Scheduled for {{ Illuminate\Support\Carbon::parse($delivery->scheduled_at,'UTC')->tz($delivery->timezone)->format('j M Y · H:i P') }} · {{ $delivery->timezone }}</div>
        @if($delivery->reason)<p class="mt-2 mb-0">{{ $delivery->reason }}</p>@endif
        <details class="mt-3">
            <summary>Message details</summary>
            <p class="mt-2" dir="auto" style="white-space:pre-wrap">{{ $delivery->body }}</p>
            @if($delivery->template)<div>Template · {{ $delivery->template }}</div>@endif
            @if($delivery->provider_id)<div>Provider ID · {{ $delivery->provider_id }}</div>@endif
            <small>Updated {{ $delivery->updated_at }} UTC</small>
        </details>
        @if($delivery->status==='scheduled')
            <form class="mt-3" method="post" action="{{ route('communications.cancel',$delivery->id) }}">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm">Cancel reminder</button>
            </form>
        @endif
    </article>
@empty
    <section class="panel p-4"><h2 class="h5">No scheduled reminders yet</h2><p>Approve a reminder in Recovery, then choose Schedule follow-ups.</p><a href="{{ route('recovery') }}">Open Recovery →</a></section>
@endforelse
{{ $history->links('pagination::simple-bootstrap-5') }}
@endsection
