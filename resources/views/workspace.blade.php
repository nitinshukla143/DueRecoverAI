@extends('layouts.app')
@section('title', 'Business settings')
@section('content')
<section class="preview bg-body mx-auto setup rounded-5 p-4 p-sm-5 mt-4">
    <p class="eyebrow">{{ $workspace ? 'WORKSPACE' : 'STEP 2 OF 2 · BUSINESS' }}</p>
    <h1>{{ $workspace ? 'Business settings' : 'Set up your business' }}</h1>
    <p class="text-body-secondary">Choose the defaults for your workspace. You can change them later.</p>
    @unless($workspace)<a class="btn btn-outline-primary mb-3" href="{{ route('customer.index') }}">My invoices</a> <a class="btn border mb-3" href="{{ route('team') }}">Join or open a team</a>@endunless
    <form method="post" action="{{ $workspace ? route('workspaces.update', $workspace->id) : route('workspaces.store') }}" class="row g-3">
        @csrf
        @if($workspace) @method('PUT') @endif
        <label class="col-12">{{ __('Business name') }}<input class="form-control" name="name" maxlength="255" required autocomplete="organization" value="{{ old('name', $workspace?->name) }}"></label>
        <label class="col-12">Industry template (optional)
            <select class="form-select" name="industry">
                <option value="">Other · start with a blank invoice</option>
                @foreach($industries as $key=>$item)
                    <option value="{{ $key }}" @selected(old('industry',$workspace?->industry)===$key)>{{ $item['label'] }} · {{ $item['days'] }} days</option>
                @endforeach
            </select>
            <small class="text-body-secondary">Suggests a description and payment terms. You decide whether to use them.</small>
        </label>
        <label class="col-sm-6">{{ __('Base currency') }}
            <select class="form-select" name="currency" required>
                <option value="">Choose currency</option>
                @foreach($currencies as $code)<option @selected(old('currency', $workspace?->currency) === $code)>{{ $code }}</option>@endforeach
            </select>
        </label>
        <label class="col-sm-6">{{ __('Preferred language') }}
            <select class="form-select" name="locale">
                @foreach($locales as $code => $label)<option value="{{ $code }}" @selected(old('locale', $workspace?->locale ?? 'en') === $code)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <label class="col-12">{{ __('Time zone') }}
            <select class="form-select" name="timezone" @if(!old('timezone') && !$workspace) data-detect-zone @endif>
                @foreach($zones as $zone)<option @selected(old('timezone', $workspace?->timezone ?? 'UTC') === $zone)>{{ $zone }}</option>@endforeach
            </select>
        </label>
        <div class="col-12 d-flex align-items-center gap-4 mt-4">
            <button class="btn btn-primary px-4 py-3">{{ __($workspace ? 'Save changes' : 'Open dashboard') }} →</button>
            @if($workspace)<a href="{{ route('dashboard') }}">{{ __('Cancel') }}</a>@endif
        </div>
    </form>
</section>
@endsection
