@extends('layouts.workspace')
@section('title','Schedule follow-ups')
@section('workspace')
<p class="eyebrow text-break">{{ $row->number }} · {{ $row->name }}</p>
<h1>Schedule follow-ups</h1>
<p class="text-body-secondary">Choose one channel below. Each date uses the same message. Payments cancel outstanding dates. Active disputes and promises block individual reminders.</p>
<div class="row g-3">
@foreach($options as $channel=>$item)
    <div class="col-xl-6">
        <form method="post" action="{{ route('communications.store',$row->id) }}" class="panel p-4 h-100 d-flex flex-column gap-3">
            @csrf
            <input type="hidden" name="channel" value="{{ $channel }}">
            <input type="hidden" name="signature" value="{{ $item['signature'] }}">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="h5 fw-bold mb-0">{{ $channel==='email' ? 'Email' : 'WhatsApp' }}</h2>
                <span class="badge {{ $item['live'] ? 'text-bg-warning' : 'text-bg-light' }}">{{ $item['live'] ? 'Live delivery' : 'Simulation' }}</span>
            </div>
            <strong class="text-break">{{ $item['recipient'] ?: 'No phone number' }}</strong>
            @if($channel==='whatsapp')
                <small class="text-body-secondary text-break">Meta template · {{ $item['template'] }} · {{ App\Services\FollowUps::LOCALES[$row->locale] }}. Verify the registered wording matches this preview.</small>
            @else
                <small class="text-body-secondary text-break">Subject · Invoice {{ $row->number }}</small>
            @endif
            <div class="bg-body-tertiary p-3 rounded-3 text-break" dir="auto" style="white-space:pre-wrap">{{ $item['body'] }}</div>
            @if($item['blocked'])
                <p class="text-danger">Recipient opted out. Delivery is blocked for this channel.</p>
            @elseif($item['planned'])
                <a href="{{ route('communications') }}">View scheduled dates and history →</a>
            @elseif($channel==='whatsapp' && !$row->whatsapp_opt_in)
                <p>To use WhatsApp, record permission and an international number in <a href="{{ route('customers') }}">Customers</a>.</p>
            @else
                <label>First reminder
                    <input required class="form-control" name="start" type="datetime-local" value="{{ old('start',now($workspace->timezone)->addDay()->format('Y-m-d').'T09:00') }}">
                </label>
                <label>Recipient time zone
                    <select name="timezone" class="form-select">
                        @foreach($zones as $zone)<option @selected(old('timezone',$workspace->timezone)===$zone)>{{ $zone }}</option>@endforeach
                    </select>
                </label>
                <div class="row g-2">
                    <label class="col-6">Messages
                        <select name="count" class="form-select">
                            @foreach([1,2,3] as $count)<option @selected(old('count',1)==$count)>{{ $count }}</option>@endforeach
                        </select>
                    </label>
                    <label class="col-6">Days apart
                        <input name="interval" class="form-control" type="number" min="1" max="30" required value="{{ old('interval',3) }}">
                    </label>
                </div>
                @if($item['metered'])<p>Each reminder accepted by WhatsApp uses one credit. Dates without credit will be skipped. <a href="{{ route('credits') }}">Check balance</a></p>@endif
                <label class="mt-auto"><input type="checkbox" class="form-check-input" name="authorize" value="1" required> {{ $item['live'] ? 'I authorize sending these reminders to this recipient.' : 'I understand this is a simulation. No message will be sent.' }}</label>
                <button class="btn btn-primary">{{ $item['live'] ? 'Schedule delivery' : 'Schedule simulation' }}</button>
            @endif
        </form>
    </div>
@endforeach
</div>
@endsection
