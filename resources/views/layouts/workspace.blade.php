@extends('layouts.app')

@section('content')
@php

    $navigation = [
        'Overview'=>['dashboard'=>'Overview','command'=>'Command Center','analytics'=>'Analytics'],
        'Receivables'=>['customers'=>'Customers','invoices'=>'Invoices','imports'=>'Import invoices','review'=>'Payment review','negotiations'=>'Payment plans'],
        'Collections'=>['intelligence'=>'Collection priorities','recovery'=>'Recovery','inbox'=>'Inbox','communications'=>'Communications','voice'=>'Voice agent','workflows'=>'Workflows'],
        'Finance'=>['cfo'=>'Virtual CFO','copilot'=>'Financial copilot','cash.plan'=>'Cash plan','scenarios'=>'Scenarios','bank'=>'Bank reconciliation','feeds'=>'Bank feeds','accounting'=>'Accounting'],
        'Manage'=>['team'=>'Team','billing'=>'Billing','regional'=>'Region & privacy'],
    ];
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
                    <input type="search" class="form-control form-control-sm mb-2" data-menu-search aria-label="{{ __('Find a tool') }}" placeholder="{{ __('Find a tool') }}" hidden>
                    <nav class="nav nav-pills flex-column gap-1" aria-label="{{ __('Workspace tools') }}">
                        @foreach($navigation as $group=>$links)
                            <div data-menu-group>
                                <p class="small fw-semibold text-body-secondary text-uppercase mt-3 mb-1 px-2">{{ __($group) }}</p>
                                @foreach($links as $key=>$text)
                                    <a @if(request()->routeIs($key,$key.'.*')) aria-current="page" @endif class="nav-link py-2 px-2 {{ request()->routeIs($key,$key.'.*') ? 'active' : '' }}" href="{{ route($key) }}">{{ __($text) }}</a>
                                @endforeach
                            </div>
                        @endforeach
                        @can('super-admin')<a class="nav-link" href="{{ route('admin') }}">Super admin</a>@endcan
                        <a class="nav-link {{ request()->routeIs('workspaces.*') ? 'active' : '' }}" @if(request()->routeIs('workspaces.*')) aria-current="page" @endif href="{{ $settings }}">{{ __('Business settings') }}</a>
                    </nav>
                    <p class="small text-body-secondary mt-3" data-menu-empty role="status" hidden>{{ __('No matching tools. Try another name.') }}</p>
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
