@extends('layouts.workspace')
@section('title',__('Region & privacy'))
@section('workspace')
<div class="d-flex align-items-center gap-3 flex-wrap mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-2">{{ $workspace->locale }} · {{ $workspace->timezone }} · {{ $workspace->currency }}</p>
        <h1>{{ __('Region & privacy') }}</h1>
    </div>
    <a class="btn border" href="{{ route('workspaces.edit',$workspace->id) }}">{{ __('Business settings') }}</a>
</div>
@if($customer)
    <section class="panel p-4 mb-4 text-break">
        <h2 class="h4">{{ $customer->name }}</h2>
        <p>{{ __('Permission applies to this destination across the workspace.') }}</p>
        @foreach(['email'=>$customer->email,'whatsapp'=>$customer->phone] as $channel=>$address)
            @continue(!$address)
            @php($allowed=$channel==='email'?$customer->email_opt_in:$customer->whatsapp_opt_in)
            <form method="post" action="{{ route('regional.consent',$customer->id) }}" class="border-top py-3">
                @csrf
                <input type="hidden" name="channel" value="{{ $channel }}">
                <input type="hidden" name="address" value="{{ $address }}">
                <strong>{{ $channel==='email'?__('Email'):'WhatsApp' }} · {{ $address }}</strong>
                <span class="badge {{ $blocked[$channel]?'text-bg-danger':($allowed?'text-bg-success':'text-bg-secondary') }}">{{ __($blocked[$channel]?'Blocked':($allowed?'Granted':'No explicit consent')) }}</span>
                <label class="d-block mt-3">{{ __('Evidence reference') }}<input name="evidence" class="form-control" required minlength="4" maxlength="160"></label>
                <div class="d-flex gap-2 mt-3 flex-wrap">
                    <button class="btn btn-primary" name="decision" value="grant">{{ __('Record permission') }}</button>
                    <button class="btn btn-outline-danger" name="decision" value="withdraw">{{ __('Withdraw permission') }}</button>
                </div>
            </form>
        @endforeach
        <a class="btn border" href="{{ route('regional.export',$customer->id) }}">{{ __('Download customer record') }} · JSON</a>
        <a class="btn btn-link" href="{{ route('customers') }}">{{ __('Customers') }}</a>
    </section>
@else
    <section class="panel p-4 mb-4">
        <h2 class="h5">{{ __('Exchange rates') }}</h2>
        <p>{{ __('Enter the base currency value of one foreign unit. Estimates only.') }}</p>
        <form method="post" action="{{ route('regional.rate') }}" class="row g-3 align-items-end">
            @csrf
            <label class="col-md-3">{{ __('Currency') }}
                <select class="form-select" name="currency">
                    @foreach(App\Services\Regional::CURRENCIES as $code)
                        @if($code!==$workspace->currency)<option @selected(old('currency')===$code)>{{ $code }}</option>@endif
                    @endforeach
                </select>
            </label>
            <label class="col-md-3">{{ __('Rate') }} · {{ $workspace->currency }}<input name="rate" class="form-control" inputmode="decimal" value="{{ old('rate') }}" required placeholder="1.0850"></label>
            <label class="col-md-4">{{ __('Effective date') }}<input type="date" class="form-control" name="effective_on" required value="{{ $today }}" max="{{ $today }}"></label>
            <div class="col-md-2"><button class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
        @foreach($rates as $rate)
            <div class="mt-3 border-top pt-2 d-flex flex-wrap gap-2 justify-content-between"><strong dir="ltr">1 {{ $rate->currency }} = {{ str_contains((string)$rate->rate,'.') ? rtrim(rtrim((string)$rate->rate,'0'),'.') : $rate->rate }} {{ $rate->base }}</strong><span>{{ App\Services\Regional::date($rate->effective_on) }}</span></div>
        @endforeach
    </section>
    <section class="panel p-4 mb-4">
        <h2 class="h5">{{ __('Privacy controls') }}</h2>
        <form method="post" action="{{ route('regional.privacy') }}">
            @csrf
            @foreach(['private_ai'=>'Disable external AI processing','strict_email'=>'Require explicit consent for email reminders'] as $key=>$label)
                <input type="hidden" name="{{ $key }}" value="0">
                <label class="d-block py-2"><input type="checkbox" class="form-check-input" name="{{ $key }}" value="1" @checked($workspace->$key)> {{ __($label) }}</label>
            @endforeach
            <div class="mt-3 d-flex gap-2 flex-wrap">
                <button class="btn btn-primary">{{ __('Save changes') }}</button>
                <a class="btn border" href="{{ route('customers') }}">{{ __('Manage consent') }}</a>
            </div>
        </form>
    </section>
    <details class="panel p-4 mb-4">
        <summary class="fw-semibold">{{ __('Message retention') }}</summary>
        <form class="mt-3" method="post" action="{{ route('regional.redact') }}" data-confirm="{{ __('Permanently redact eligible messages?') }}">
            @csrf
            <p>{{ __('Remove read inbox text and closed reply copies. Sender addresses and payment records remain.') }}</p>
            <label>{{ __('Keep days') }}<input class="form-control" type="number" name="days" value="365" min="30" max="3650" required></label>
            <label class="d-block my-3"><input type="checkbox" name="confirm" value="1" required> {{ __('I understand this cannot be undone.') }}</label>
            <button class="btn btn-outline-danger">{{ __('Redact up to 500 messages') }}</button>
        </form>
    </details>
@endif
<section class="panel p-4 text-break">
    <h2 class="h5">{{ __('Consent history') }}</h2>
    @forelse($events as $event)
        <div class="border-top py-2">
            <small>{{ $event->created_at }} UTC · {{ $event->channel }} @if($event->customer_id) · {{ __('Customer') }} #{{ $event->customer_id }} @endif</small>
            <div><strong>{{ __($event->granted?'Granted':'Withdrawn') }}</strong> · {{ $event->evidence }}</div>
        </div>
    @empty
        <p>{{ __('No consent changes yet.') }}</p>
    @endforelse
    {{ $events->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
