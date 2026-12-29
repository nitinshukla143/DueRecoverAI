@php
    $site = request()->routeIs('home','features','demo','plans','help','contact','privacy','terms','login','register','password.request','password.reset');
    $links = ['features'=>'Features','demo'=>'Product tour','plans'=>'Pricing','help'=>'Help'];
@endphp
@php($portalBrand=request()->routeIs('portal.*')?($workspace->brand_name??null):null)
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icon-192.png">
    <meta name="theme-color" content="#4f46e5">
    <title>{{ $portalBrand??config('app.name') }} · @yield('title')</title>
    @if($site)
        <link rel="icon" type="image/svg+xml" href="{{ asset('mark.svg') }}">
        @if(request()->routeIs('login','register','password.*'))
            <meta name="robots" content="noindex">
        @else
            <meta name="description" content="@yield('description', 'Review overdue invoices, track client replies and record verified payments with DueRecover AI.')">
            <link rel="canonical" href="{{ url()->current() }}">
        @endif
    @endif
    <script src="{{ asset('theme.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php($desk=View::hasSection('workspace-shell'))
<body class="{{ $site?'public-site':'app-ui' }} {{ $desk?'desk':'' }}">
    <a href="#main" class="visually-hidden-focusable btn btn-primary position-absolute top-0 start-0 z-3">Skip to content</a>
    <header class="container d-flex justify-content-between align-items-center {{ $site?'site-header':'py-4' }}">
        @if($desk)
            <button class="btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu" aria-label="{{ __('Workspace menu') }}">@include('tool-icon',['icon'=>'menu'])</button>
        @endif
        @if($portalBrand)
            <div class="d-flex gap-2 align-items-center text-break fw-bold">@include('brand-mark')<div>{{ $portalBrand }}<div class="small fw-normal">{{ $workspace->brand?->tagline }}</div></div></div>
        @else
        <a class="brand d-flex align-items-center gap-2" href="{{ route($desk?'dashboard':'home') }}">
            <svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">
                <rect width="36" height="36" rx="11" fill="#4f46e5"/>
                <path d="M10 24V10h8a8 8 0 1 1 0 16h-2m-2-9 4 4 8-9" fill="none" stroke="white" stroke-width="3" stroke-linejoin="round"/>
            </svg>
            {{ $portalBrand??config('app.name') }}
        </a>
        @endif
        @if($site)
            <nav id="site-links" aria-label="Main navigation" class="site-links">
                @foreach($links as $key=>$label)
                    <a href="{{ route($key) }}" @if(request()->routeIs($key)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @if($desk)
            <div class="desk-path"><span>{{ __('Workspace') }}</span> @include('tool-icon',['icon'=>'next']) <strong>@yield('title')</strong></div>
        @endif
        <nav class="d-flex gap-2 align-items-center" aria-label="Account">
            @if($desk)
                <a href="{{ route('support') }}" class="icon-tool d-none d-md-grid" aria-label="{{ __('Support') }}">@include('tool-icon',['icon'=>'support'])</a>
            @endif
            <button id="theme" aria-label="Toggle dark mode" class="btn border rounded-circle" type="button">◐</button>
            @unless(request()->routeIs('portal.*'))
            @guest
                @if($site && !request()->routeIs('register','login','password.*'))
                    <a class="btn btn-primary d-none d-lg-inline-flex order-last" href="{{ route('register') }}">Start free</a>
                @endif
                @unless(request()->routeIs('login'))
                    <a class="btn btn-link" href="{{ route('login') }}">Sign in</a>
                @endunless
            @else
                @if($site)
                    <a class="btn btn-primary" href="{{ route('dashboard') }}">Dashboard</a>
                @elseif($desk)
                    <details class="profile-menu">
                        <summary aria-label="Account menu">{{ Str::upper(Str::substr(auth()->user()->name,0,1)) }}</summary>
                        <div class="panel">
                            <strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small>
                            <a href="{{ route('security') }}">Account security</a>
                            <a href="{{ route('customer.index') }}">My invoices</a>
                            <a href="{{ route('team') }}">My teams</a>
                            <form action="{{ route('logout') }}" method="post">@csrf<button class="btn border w-100">{{ __('Sign out') }}</button></form>
                        </div>
                    </details>
                @else
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn border">{{ __('Sign out') }}</button></form>
                @endif
            @endguest
            @endunless
            @if($site)
                <button type="button" class="btn site-toggle d-lg-none" aria-label="Navigation menu" aria-controls="site-links" aria-expanded="false" hidden>
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                </button>
            @endif
        </nav>
    </header>
    <main id="main" tabindex="-1" class="container pb-5">
        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if(session('security_alert'))
            <div class="alert alert-warning" role="alert">{{ session('security_alert') }} <a href="{{ route('security') }}">Review activity</a></div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        @yield('content')
    </main>
    @if($site)
        @include('site-footer')
    @endif
</body>
</html>
