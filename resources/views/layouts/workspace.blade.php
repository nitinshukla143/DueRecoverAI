@extends('layouts.app')

@section('content')
@php

    $navigation = [
        'Overview'=>['dashboard'=>'Overview','guide'=>'Getting started','support'=>'Support','command'=>'Command Center','analytics'=>'Analytics'],
        'Receivables'=>['customers'=>'Customers','documents'=>'Documents','invoices'=>'Invoices','inventory'=>'Inventory','invoice-automation'=>'Invoice automation','imports'=>'Import invoices','review'=>'Payment review','negotiations'=>'Payment plans'],
        'Collections'=>['weekly'=>'Weekly review','intelligence'=>'Collection priorities','recovery'=>'Recovery','inbox'=>'Inbox','communications'=>'Communications','voice'=>'Voice agent','workflows'=>'Workflows'],
        'Finance'=>['books'=>'General ledger','cfo'=>'Virtual CFO','copilot'=>'Financial copilot','cash.plan'=>'Cash plan','scenarios'=>'Scenarios','bank'=>'Bank reconciliation','feeds'=>'Bank feeds','accounting'=>'Accounting'],
        'Manage'=>['team'=>'Team','billing'=>'Billing','affiliates'=>'Affiliates','regional'=>'Region & privacy'],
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
                    <a class="d-block mt-2" href="{{ route('customer.index') }}">My invoices</a>
                    <a class="d-block mt-2" href="{{ route('security') }}">Account security</a>
                    <details class="mt-2 small"><summary>Email verification and codes</summary>
                        <form action="{{ route('security.save') }}" method="post" class="vstack gap-2 mt-2">
                            @csrf
                            @if(!auth()->user()->hasVerifiedEmail())
                                <p>Verify your address before receiving live financial alerts.</p>
                                <button class="btn btn-outline-primary btn-sm">Send verification link</button>
                            @elseif(auth()->user()->authenticator_secret)
                                <a href="{{ route('security') }}">Manage your authenticator</a>
                            @else
                                <label>Current password<input type="password" name="current_password" autocomplete="current-password" class="form-control" required></label>
                                <input type="hidden" name="enable" value="{{ auth()->user()->login_code ? 0 : 1 }}">
                                <button class="btn btn-outline-primary btn-sm">{{ auth()->user()->login_code ? 'Disable' : 'Enable' }} email sign-in codes</button>
                            @endif
                        </form>
                    </details>
                </div>
            </div>
        </aside>
    </div>
    <div class="col-lg-9" id="workspace">
        @if(config('billing.credits.enabled') && request()->routeIs('dashboard','communications*','voice*','billing'))
            @php($wallets=Illuminate\Support\Facades\DB::table('credit_wallets')->where('workspace_id',$workspace->id)->pluck('balance','channel'))
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach(config('billing.credits.packs') as $channel=>$pack)
                    @php($remaining=$wallets[$channel]??0)
                    <a href="{{ route('credits') }}" class="btn btn-sm {{ $remaining<=$pack['low']?'btn-warning':'btn-outline-primary' }}">{{ $channel==='voice'?'Voice':'WhatsApp' }} · {{ $remaining }} credits {{ $remaining<=$pack['low']?'· Low balance':'' }}</a>
                @endforeach
            </div>
        @endif
        @yield('workspace')
    </div>
</div>
@endsection
