@extends('layouts.app')
@php
    [$title, $action, $submit] = match ($mode) {
        'login' => ['Welcome back', 'login.store', 'Sign in'],
        'register' => ['Create your account', 'register.store', 'Continue to business setup'],
        'forgot' => ['Reset your password', 'password.email', 'Email reset link'],
        'reset' => ['Choose a new password', 'password.update', 'Save new password'],
    };
@endphp
@section('title', $title)
@section('content')
<div class="access-grid">
<aside class="access-intro">
    <p class="eyebrow">DueRecover AI</p>
    <h2>{{ $mode==='register'?'Start with one client.':'Your invoice workspace.' }}</h2>
    <p>{{ $mode==='register'?'Add your business details next. Your free workspace includes '.config('billing.plans.free.invoices').' invoices per month.':'Review client replies, check balances and decide who needs a reminder today.' }}</p>
    <a href="{{ route('demo') }}">Watch the product tour →</a>
</aside>
<section class="preview bg-body mx-auto w-100 account rounded-5 p-4 p-sm-5">
    <p class="eyebrow">{{ $mode === 'register' ? 'STEP 1 OF 2 · ACCOUNT' : 'ACCOUNT ACCESS' }}</p>
    <h1>{{ $title }}</h1>
    @if($mode === 'forgot')<p>Enter your account email to request a single-use link.</p>@endif
    <form method="post" action="{{ route($action) }}" class="vstack gap-3 mt-4">
        @csrf
        @if($mode === 'reset')<input type="hidden" name="token" value="{{ request()->route('token') }}">@endif
        @if($mode === 'register')
            <label>Full name<input class="form-control" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="255" required></label>
        @endif
        <label>Email address<input class="form-control" name="email" type="email" value="{{ old('email', request()->string('email')) }}" autocomplete="email" required></label>
        @if($mode !== 'forgot')
            <label>Password<input class="form-control" type="password" name="password" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required></label>
            @if($mode === 'login')
                <div class="d-flex flex-wrap justify-content-between gap-2 small">
                    <label><input type="checkbox" class="form-check-input" name="remember" value="1"> Remember me</label>
                    <a href="{{ route('password.request') }}">Forgot password?</a>
                </div>
            @else
                <small class="text-body-secondary">Use at least 10 characters, up to 72 bytes.</small>
                <label>Confirm password<input class="form-control" type="password" name="password_confirmation" autocomplete="new-password" required></label>
            @endif
        @endif
        @if($mode==='register')
            <small class="text-body-secondary">Before you continue, review our <a href="{{ route('terms') }}">terms of use</a> and <a href="{{ route('privacy') }}">privacy information</a>.</small>
        @endif
        <button class="btn btn-primary py-3">{{ $submit }} →</button>
    </form>
    <div class="text-center mt-4 small">
        @if($mode === 'login')New here? <a href="{{ route('register') }}">Create an account</a>
        @else<a href="{{ route('login') }}">Back to sign in</a>@endif
    </div>
</section>
</div>
@endsection
