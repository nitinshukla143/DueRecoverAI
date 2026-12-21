@extends('layouts.app')

@section('content')
@php

    $settings = route('workspaces.edit', $workspace->id);
@endphp
<div class="row g-4 align-items-start">
    <div class="col-lg-3 workspace-menu">
        <button class="btn border d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu">☰ {{ __('Workspace menu') }}</button>
        <aside class="offcanvas-lg offcanvas-start" tabindex="-1" id="menu" aria-label="Workspace navigation">
            <div class="offcanvas-header"><button class="btn-close ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Close"></button></div>
            <div class="offcanvas-body">
                <div class="panel w-100 p-3">
                    <p class="small text-body-secondary mb-1">{{ __('Workspace') }}</p>
                    <strong class="d-block text-break">{{ $workspace->name }}</strong>
                    <a class="small" href="{{ route('agency') }}">{{ __('Agency & workspaces') }} ↗</a>
                    <hr>
                    <nav class="nav nav-pills flex-column gap-1">
                        @foreach(['dashboard'=>'Overview','command'=>'Command Center','cfo'=>'Virtual CFO','copilot'=>'Financial copilot','intelligence'=>'Collection priorities','analytics'=>'Analytics','customers'=>'Customers','invoices'=>'Invoices','recovery'=>'Recovery','negotiations'=>'Payment plans','inbox'=>'Inbox','team'=>'Team','workflows'=>'Workflows','communications'=>'Communications','voice'=>'Voice agent','accounting'=>'Accounting','imports'=>'Import invoices','review'=>'Payment review','bank'=>'Bank reconciliation','billing'=>'Billing','regional'=>'Region & privacy'] as $key=>$text)
                            <a @if(request()->routeIs($key,$key.'.*')) aria-current="page" @endif class="nav-link {{ request()->routeIs($key,$key.'.*') ? 'active' : '' }}" href="{{ route($key) }}">{{ __($text) }}</a>
                        @endforeach
                        @can('super-admin')<a class="nav-link" href="{{ route('admin') }}">Super admin</a>@endcan
                        <a class="nav-link {{ request()->routeIs('workspaces.*') ? 'active' : '' }}" @if(request()->routeIs('workspaces.*')) aria-current="page" @endif href="{{ $settings }}">{{ __('Business settings') }}</a>
                    </nav>
                    <hr>
                    <span class="small text-break">{{ auth()->user()->email }}</span>
                </div>
            </div>
        </aside>
    </div>
    <div class="col-lg-9" id="workspace">
        @yield('workspace')
    </div>
</div>
@endsection
