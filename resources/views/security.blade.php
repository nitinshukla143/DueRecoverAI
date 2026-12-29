@extends('layouts.app')
@section('title', 'Account security')
@section('content')
<div class="py-4">
    <a href="{{ route('dashboard') }}">← Dashboard</a>
    <h1 class="mt-3">Account security</h1>
    <p class="text-body-secondary text-break">{{ $user->email }} · Current IP {{ request()->ip() }}</p>
    <section class="panel p-4 mb-4">
        <h2 class="h4">Passkeys</h2>
        <p>Sign in with your device PIN, fingerprint or face. Existing sign-in codes still apply.</p>
        <form data-device-form class="vstack gap-2" method="post" action="{{ route('device.enroll') }}">
            @csrf
            <label>Current password<input class="form-control" type="password" name="current_password" autocomplete="current-password" required></label>
            @if($user->authenticator_secret)
                <label>Current authenticator or recovery code<input class="form-control" name="factor" autocomplete="one-time-code" required></label>
            @endif
            @foreach($devices as $device)
                <div class="d-flex align-items-center gap-2 justify-content-between">
                    <span class="text-break">{{ $device->name }} · Last used {{ $device->last_used_at ?? 'Never' }}</span>
                    <button class="btn btn-outline-danger btn-sm" data-remove="{{ $device->id }}">Remove</button>
                </div>
            @endforeach
        {{ $devices->withQueryString()->links('pager') }}
            <label>Device name<input class="form-control" name="name" maxlength="60" placeholder="My phone"></label>
            <button class="btn btn-outline-primary" data-device-add disabled>Add passkey</button>
        </form>
        <div role="status" class="small mt-2" data-device-status>Registration requires a compatible browser and HTTPS or localhost.</div>
    </section>
    @if($codes)
        <section class="alert alert-warning" role="alert">
            <h2 class="h5">Save these recovery codes now</h2>
            <p>Keep them offline. Each works once. Leaving this page hides them and any previous set is invalid.</p>
            <div class="row row-cols-1 row-cols-md-2">@foreach($codes as $code)<code class="col py-1 text-body">{{ $code }}</code>@endforeach</div>
            <a class="btn btn-dark mt-3" href="{{ route('security') }}">I saved my codes</a>
        </section>
    @endif
    <form method="post" action="{{ route('security.update') }}" class="vstack gap-4">
        @csrf
        <div class="row g-4">
            <section class="col-lg-6"><div class="border rounded-4 p-4 h-100">
                <h2 class="h4">Authenticator app</h2>
                @if($setup)
                    <p>Enter this private key in your authenticator as a time-based account. Confirm within ten minutes.</p>
                    <code class="text-break fs-5">{{ $setup }}</code>
                    <label class="d-block my-3">Six-digit code<input class="form-control" name="factor" inputmode="numeric" autocomplete="one-time-code"></label>
                    <button class="btn btn-primary" name="action" value="confirm">Confirm setup</button>
                @elseif($user->authenticator_secret)
                    <p><span class="badge text-bg-success">Enabled</span> · {{ count($user->recovery_codes) }} recovery codes left</p>
                    <button class="btn btn-outline-primary mb-2" name="action" value="regenerate">Replace recovery codes</button>
                    <button class="btn btn-outline-danger mb-2" name="action" value="disable">Disable authenticator</button>
                @else
                    <p>Use a time-based code at sign-in. Activation replaces email codes.</p>
                    <button class="btn btn-primary" name="action" value="begin">Set up authenticator</button>
                @endif
            </div></section>
            <section class="col-lg-6"><div class="border rounded-4 p-4 h-100">
                <h2 class="h4">Allowed networks</h2>
                <label class="w-100">Up to 20 IP addresses or CIDR ranges
                    <textarea class="form-control my-2" name="allowed_ips" rows="2">{{ implode("\n",$user->allowed_ips ?? []) }}</textarea>
                </label>
                <p class="small">Leave empty for any network. Include your current IP. A changing address could lock you out.</p>
                <button class="btn btn-outline-primary" name="action" value="ips">Save networks</button>
            </div></section>
        </div>
        <div class="bg-body-tertiary rounded-4 p-4">
            <h2 class="h5">Confirm changes</h2>
            <p>Enter your credentials before choosing an action. Changing protection signs out other devices.</p>
            <div class="row g-3">
                <label class="col-md-6">Current password<input class="form-control" type="password" name="current_password" autocomplete="current-password" required></label>
                @if($user->authenticator_secret)
                    <label class="col-md-6">Fresh authenticator or recovery code<input class="form-control" name="factor" autocomplete="one-time-code" required></label>
                @endif
            </div>
        </div>
        <section>
            <h2 class="h4">Active sessions</h2>
            @foreach($sessions as $device)
                <div class="border-bottom py-3 d-flex flex-wrap justify-content-between gap-2">
                    <div class="text-break">{{ $device->address }} · {{ $device->last_seen }}<br><small>{{ $device->agent }}</small></div>
                    @if($device->fingerprint === session('account_session.fingerprint'))
                        <strong class="text-success">This device</strong>
                    @else
                        <button class="btn btn-outline-danger" name="action" value="revoke" formaction="{{ route('security.update',['device'=>$device->id]) }}">Sign out device</button>
                    @endif
                </div>
            @endforeach
        {{ $sessions->withQueryString()->links('pager') }}
            <button class="btn btn-outline-danger mt-3" name="action" value="others">Sign out all other devices</button>
        </section>
    </form>
    <h2 class="h4 mt-5">Recent activity</h2>
    <p>Security events · {{ config('app.timezone') }} · Review unfamiliar sign-ins and repeated failures.</p>
    @foreach($events as $event)
        <div class="border-top py-3 text-break">
            @if($event->flagged)<span class="badge text-bg-warning">Review</span>@endif
            <strong>{{ $event->event }}</strong> · {{ $event->created_at }} · {{ $event->address }}
            <div class="small text-body-secondary">{{ $event->agent }}</div>
        </div>
    @endforeach
        {{ $events->withQueryString()->links('pager') }}
</div>
@endsection
