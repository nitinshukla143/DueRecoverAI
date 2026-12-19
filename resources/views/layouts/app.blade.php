@php($portalBrand=request()->routeIs('portal.*')?($workspace->brand_name??null):null)
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $portalBrand??config('app.name') }} · @yield('title')</title>
    <script src="{{ asset('theme.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main" class="visually-hidden-focusable btn btn-primary position-absolute top-0 start-0 z-3">Skip to content</a>
    <header class="container py-4 d-flex justify-content-between align-items-center">
        @if($portalBrand)
            <div class="d-flex gap-2 align-items-center text-break fw-bold">@include('brand-mark')<div>{{ $portalBrand }}<div class="small fw-normal">{{ $workspace->brand?->tagline }}</div></div></div>
        @else
        <a class="brand d-flex align-items-center gap-2" href="{{ route('home') }}">
            <svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">
                <rect width="36" height="36" rx="11" fill="#4f46e5"/>
                <path d="M10 24V10h8a8 8 0 1 1 0 16h-2m-2-9 4 4 8-9" fill="none" stroke="white" stroke-width="3" stroke-linejoin="round"/>
            </svg>
            {{ $portalBrand??config('app.name') }}
        </a>
        @endif
        <nav class="d-flex gap-2 align-items-center" aria-label="Account">
            <button id="theme" aria-label="Toggle dark mode" class="btn border rounded-circle" type="button">◐</button>
            @unless(request()->routeIs('portal.*'))
            @guest
                @unless(request()->routeIs('login'))
                    <a class="btn btn-link" href="{{ route('login') }}">Sign in</a>
                @endunless
            @else
                @if(request()->routeIs('home'))
                    <a class="btn btn-primary" href="{{ route('dashboard') }}">Dashboard</a>
                @else
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn border">{{ __('Sign out') }}</button></form>
                @endif
            @endguest
            @endunless
        </nav>
    </header>
    <main id="main" tabindex="-1" class="container pb-5">
        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
