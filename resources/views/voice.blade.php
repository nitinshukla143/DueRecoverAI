@extends('layouts.workspace')
@section('title','Voice agent')
@section('workspace')
@php
    use App\Services\VoiceAgent;
    use App\Services\Regional;
    $live=VoiceAgent::enabled($workspace->id) && !$workspace->private_ai;
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-2">Communications · {{ $workspace->timezone }}</p>
        <h1 class="mb-0">{{ __('Voice agent') }}</h1>
    </div>
    <a class="btn border" href="{{ route('voice') }}">All calls</a>
    <a class="btn btn-outline-primary" href="{{ route('voice',['review'=>1]) }}">Human review</a>
    <a class="btn btn-primary" href="{{ route('invoices') }}">Choose invoice</a>
</div>
@if($bill)
<section class="panel p-4 mb-4 text-break">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 class="h4 mb-0 me-auto"><a href="{{ route('invoices.show',$bill->id) }}">{{ $bill->number }}</a> · {{ $bill->customer }}</h2>
        <strong>{{ $bill->currency }} {{ Regional::money($bill->balance,$bill->currency) }} due</strong>
    </div>
    @if(!VoiceAgent::validPhone($contact->phone))
        <p class="mb-0">Add an international phone number with country code in <a href="{{ route('customers') }}">Customers</a> to start.</p>
    @else
        <div class="d-flex gap-2 flex-wrap align-items-center mb-3">
            <span>{{ $contact->phone }}</span>
            <span class="badge {{ $contact->voice_opt_in?'text-bg-success':'text-bg-warning' }}">{{ $contact->voice_opt_in?'Voice permission recorded':'Permission required' }}</span>
            <a href="{{ route('regional',['customer'=>$contact->id]) }}">Consent history</a>
        </div>
        <details @if(!$contact->voice_opt_in) open @endif>
            <summary class="fw-semibold">{{ $contact->voice_opt_in?'Withdraw voice permission':'Record voice permission' }}</summary>
            <form class="mt-3" method="post" action="{{ route('voice.store',$bill->id) }}">
                @csrf
                <input type="hidden" name="phone" value="{{ $contact->phone }}">
                @if(!$contact->voice_opt_in)
                    <label class="mb-2"><input class="form-check-input" type="checkbox" name="verified" value="1" required> I verified permission for automated calls to this number. WhatsApp consent is separate.</label>
                @endif
                <div class="d-flex flex-wrap gap-2 align-items-end">
                    <label class="flex-grow-1">Evidence reference<input name="evidence" required minlength="4" maxlength="160" class="form-control" placeholder="Ticket or form ID"></label>
                    <button class="btn {{ $contact->voice_opt_in?'btn-outline-danger':'btn-primary' }}" name="action" value="{{ $contact->voice_opt_in?'withdraw':'grant' }}">{{ $contact->voice_opt_in?'Withdraw and cancel calls':'Save permission' }}</button>
                </div>
            </form>
        </details>
        @if($contact->voice_opt_in && $bill->balance)
            <form method="post" class="row g-3 mt-2 border-top" action="{{ route('voice.store',$bill->id) }}">
                @csrf
                <input type="hidden" name="phone" value="{{ $contact->phone }}">
                <input type="hidden" name="action" value="schedule">
                <label class="col-md-4">Call language<select name="language" class="form-select">
                    @foreach(VoiceAgent::Scripts as $code=>$script)
                        <option value="{{ $code }}" @selected(str_starts_with($code,$workspace->locale))>{{ $script[0] }}</option>
                    @endforeach
                </select></label>
                <label class="col-md-5">Start · {{ $workspace->timezone }}<input type="datetime-local" name="start" class="form-control" required value="{{ old('start',now($workspace->timezone)->addMinutes(5)->format('Y-m-d\TH:i')) }}"></label>
                <label class="col-md-3">Mode<select name="mode" class="form-select"><option value="practice">Practice</option>@if($live)<option value="live">Live call</option>@endif</select></label>
                @if($live)
                    @if(config('billing.credits.enabled'))<p>Each live call accepted by Twilio uses one voice credit, even if unanswered. <a href="{{ route('credits') }}">Check balance</a></p>@endif
                    <label><input class="form-check-input" type="checkbox" name="confirm"  value="1"> For live calls I verified the recipient’s local calling window and authorize a chargeable Twilio call. Schedule between 09:00 and 17:59 workspace time.</label>
                @endif
                <div class="d-flex gap-3 align-items-center flex-wrap"><button class="btn btn-primary">Schedule call</button><small class="text-body-secondary">Practice uses typed replies. No phone call or external analysis.</small></div>
            </form>
        @endif
    @endif
</section>
@else
    <section class="panel p-4 mb-4">
        <span class="badge text-bg-light mb-2">{{ $live?'Live calls available':'Practice only' }}</span>
        <h2 class="h4">From a call to a reviewed promise</h2>
        <p class="mb-0">Open an invoice and select Voice agent. Verify permission and schedule one call. The customer can consent to transcription, request a callback or stop calls. Only confirmed receipts reduce balances.</p>
    </section>
@endif
<details class="panel p-3 mb-4">
    <summary class="fw-semibold">Preview multilingual prompts</summary>
    @foreach(VoiceAgent::Scripts as $code=>$script)
        <div class="border-top pt-3 mt-3 text-break" lang="{{ $code }}"><strong>{{ $script[0] }}</strong><p class="mb-1">{{ sprintf($script[1],$workspace->name) }}</p><p class="mb-0">{{ $script[2] }}</p></div>
    @endforeach
</details>
<h2 class="h5 mb-3">{{ request()->boolean('review')?'Human review':'Call history' }}</h2>
@forelse($calls as $call)
<article class="panel p-4 mb-3 text-break">
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <a class="fw-bold me-auto" href="{{ route('voice',['invoice'=>$call->invoice_id]) }}">{{ $call->number }} · {{ VoiceAgent::Scripts[$call->language][0] }}</a>
        <span class="small">{{ $call->live?'Live':'Practice' }}</span>
        <span class="badge {{ $call->state==='escalated'?'text-bg-warning':'text-bg-light' }}">{{ ucfirst($call->state) }}</span>
    </div>
    <div class="small text-body-secondary my-2">{{ Carbon\CarbonImmutable::parse($call->scheduled_at,'UTC')->tz($call->timezone)->format('j M Y · H:i') }} · {{ $call->timezone }} · •••• {{ substr($call->phone,-4) }}</div>
    @if($call->reason)<p>{{ $call->reason }}</p>@endif
    @if($call->transcript)
        <blockquote class="border-start border-primary border-3 ps-3" dir="auto">{{ $call->transcript }}</blockquote>
        @php($proposal=VoiceAgent::suggestion($call->transcript,$call,now($call->timezone)->toDateString()))
        @if($proposal)<p class="fw-semibold">Suggested promise · {{ $call->currency }} {{ Regional::money($proposal['amount'],$call->currency) }} · {{ $proposal['promised_on'] }} · Unconfirmed</p>@endif
    @endif
    @if($call->recovery_id)<a href="{{ route('recovery.invoice',$call->invoice_id) }}">Open recovery review →</a>@endif
    @if(!$call->live && $call->state==='scheduled')
        <form class="mb-2" method="post" action="{{ route('voice.update',$call->id) }}">@csrf<button class="btn btn-primary" name="action" value="practice">Practice now</button></form>
    @endif
    @if($call->state==='practice')
        <form method="post" action="{{ route('voice.update',$call->id) }}" class="mb-3">
            @csrf
            <label class="w-100">Fictional transcript<textarea class="form-control" name="text" required maxlength="1500" placeholder="I will pay 100 on {{ now()->addWeek()->toDateString() }}"></textarea></label>
            <label class="d-block mb-2"><input type="checkbox" required name="accepted" value="1"> Simulate keypad consent</label>
            <button class="btn btn-primary" name="action" value="simulate">Test reply</button>
        </form>
    @endif
    @if(in_array($call->state,['scheduled','practice']))
        <form method="post" action="{{ route('voice.update',$call->id) }}">@csrf<button class="btn btn-outline-danger" name="action" value="cancel">Cancel call</button></form>
    @elseif(in_array($call->state,['review','escalated']))
        @if($call->live)
            <a href="{{ route('team.board',[$workspace->id,'invoice'=>$call->invoice_id]) }}">Open team case →</a>
            @if($call->transcript)
                <form method="post" action="{{ route('voice.update',$call->id) }}" class="my-3">
                    @csrf
                    <button class="btn btn-primary" name="action" value="review">Move to Recovery for approval</button>
                    @if($call->state==='review' && !$workspace->private_ai && config('services.openai.key'))
                        <label class="d-block my-2"><input type="checkbox" name="share" value="1"> I authorize sending this transcript and invoice amounts to OpenAI.</label>
                        <button class="btn btn-outline-primary" name="action" value="ai">Extract with AI and move to Recovery</button>
                    @endif
                </form>
            @endif
        @endif
        <form method="post" action="{{ route('voice.update',$call->id) }}" class="d-flex flex-wrap gap-2 align-items-end mt-3">
            @csrf
            <label class="flex-grow-1">Resolution reference<input class="form-control" required minlength="4" maxlength="200" name="note"></label>
            <button class="btn border" name="action" value="close">Close and clear transcript</button>
        </form>
    @endif
</article>
@empty
    <p class="panel p-4 text-body-secondary">No calls in this view.</p>
@endforelse
{{ $calls->links('pagination::simple-bootstrap-5') }}
@endsection
