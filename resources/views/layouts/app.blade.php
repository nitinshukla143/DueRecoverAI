<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} · @yield('title')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="container py-4 d-flex justify-content-between align-items-center">
        <a class="brand d-flex align-items-center gap-2" href="{{ route('home') }}">
            <svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">
                <rect width="36" height="36" rx="11" fill="#4f46e5"/>
                <path d="M10 24V10h8a8 8 0 1 1 0 16h-2m-2-9 4 4 8-9" fill="none" stroke="white" stroke-width="3" stroke-linejoin="round"/>
            </svg>
            {{ config('app.name') }}
        </a>
        <span class="small text-secondary">Product preview</span>
    </header>
    <main class="container">@yield('content')</main>
</body>
</html>
