@extends('layouts.app')

@section('workspace-shell','yes')
@section('content')
@php

    $navigation = [
        'Overview'=>['dashboard'=>'Overview','invoices'=>'Invoices','customers'=>'Customers','inbox'=>'Inbox','analytics'=>'Analytics'],
        'Receivables'=>['documents'=>'Documents','inventory'=>'Inventory','invoice-automation'=>'Invoice automation','imports'=>'Import invoices','review'=>'Payment review','negotiations'=>'Payment plans'],
        'Collections'=>['weekly'=>'Weekly review','intelligence'=>'Collection priorities','recovery'=>'Recovery','communications'=>'Communications','voice'=>'Voice agent','workflows'=>'Workflows'],
        'Finance'=>['command'=>'Command Center','books'=>'General ledger','cfo'=>'Virtual CFO','copilot'=>'Financial copilot','cash.plan'=>'Cash plan','scenarios'=>'Scenarios','bank'=>'Bank reconciliation','feeds'=>'Bank feeds','accounting'=>'Accounting'],
        'Manage'=>['guide'=>'Getting started','support'=>'Support','team'=>'Team','billing'=>'Billing','affiliates'=>'Affiliates','regional'=>'Region & privacy'],
    ];
    $settings = route('workspaces.edit', $workspace->id);
@endphp
<div class="desk-body">
    <div class="workspace-menu">
        <aside class="offcanvas-lg offcanvas-start" tabindex="-1" id="menu" aria-label="Workspace navigation">
            <div class="offcanvas-header"><strong>{{ __('Workspace menu') }}</strong><button class="btn-close ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Close"></button></div>
            <div class="offcanvas-body">
                <div class="rail-inner">
                    <a class="company-switch" href="{{ route('agency') }}" title="{{ __('Agency & workspaces') }}">
                        <span>{{ Str::upper(Str::substr($workspace->name,0,1)) }}</span>
                        <div><strong>{{ $workspace->name }}</strong><small>{{ __('Agency & workspaces') }}</small></div>
                        @include('tool-icon',['icon'=>'switch'])
                    </a>
                    <div class="rail-search">
                        @include('tool-icon',['icon'=>'search'])
                        <input type="search" class="form-control" data-menu-search aria-label="{{ __('Find a tool') }}" placeholder="{{ __('Find a tool') }}">
                        <kbd>⌘ K</kbd>
                    </div>
                    <nav class="rail-links" aria-label="{{ __('Workspace tools') }}">
                        @foreach($navigation as $group=>$links)
                            @if($loop->first)
                                <div data-menu-group>
                            @else
                                <details data-menu-group @if(collect(array_keys($links))->contains(fn($key)=>request()->routeIs($key,$key.'.*'))) open @endif>
                                    <summary>@include('tool-icon',['icon'=>$group]) {{ __($group) }} @include('tool-icon',['icon'=>'next'])</summary>
                            @endif
                            @foreach($links as $key=>$text)
                                <a class="nav-link" @if(request()->routeIs($key,$key.'.*')) aria-current="page" @endif href="{{ route($key) }}">
                                    @if($group==='Overview')@include('tool-icon',['icon'=>$key])@endif
                                    {{ __($text) }}
                                </a>
                            @endforeach
                            @if($loop->first)</div><p class="rail-label">{{ __('Workspace tools') }}</p>@else</details>@endif
                        @endforeach
                        <a class="nav-link" @if(request()->routeIs('workspaces.*')) aria-current="page" @endif href="{{ $settings }}">@include('tool-icon',['icon'=>'settings']) {{ __('Business settings') }}</a>
                        @can('super-admin')<a class="nav-link" href="{{ route('admin') }}">@include('tool-icon',['icon'=>'dashboard']) Super admin</a>@endcan
                    </nav>
                    <p class="small text-body-secondary mt-3" data-menu-empty role="status" hidden>{{ __('No matching tools. Try another name.') }}</p>
                    <div class="rail-account">
                    <a href="{{ route('security') }}">Account security</a>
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
            </div>
        </aside>
    </div>
    <nav class="mobile-dock d-lg-none" aria-label="Quick links">
        @foreach(['dashboard'=>'Overview','invoices'=>'Invoices','plus'=>'New invoice','customers'=>'Customers','inbox'=>'Inbox'] as $key=>$label)
            <a href="{{ route($key==='plus'?'invoices.create':$key) }}" @if(request()->routeIs($key,$key.'.*')) aria-current="page" @endif>@include('tool-icon',['icon'=>$key]) {{ __($label) }}</a>
        @endforeach
    </nav>
    <div id="workspace">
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
