@extends('layouts.app')
@section('title', 'Overview')
@section('content')
@php
    $sample = request()->boolean('sample');
    $local = now($workspace->timezone);
    $settings = route('workspaces.edit', $workspace->id);
@endphp
<div class="row g-4 align-items-start">
    <div class="col-lg-3">
        <button class="btn border d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu">☰ Workspace menu</button>
        <aside class="offcanvas-lg offcanvas-start" tabindex="-1" id="menu" aria-label="Workspace navigation">
            <div class="offcanvas-header"><button class="btn-close ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Close"></button></div>
            <div class="offcanvas-body">
                <div class="panel w-100 p-3">
                    <p class="small text-body-secondary mb-1">Workspace</p>
                    <strong class="d-block text-break">{{ $workspace->name }}</strong>
                    <hr>
                    <nav class="nav nav-pills flex-column gap-1">
                        <a class="nav-link active" aria-current="page" href="{{ route('dashboard') }}">Overview</a>
                        <a class="nav-link" href="{{ $settings }}">Business settings</a>
                    </nav>
                    <hr>
                    <span class="small text-break">{{ auth()->user()->email }}</span>
                </div>
            </div>
        </aside>
    </div>
    <div class="col-lg-9">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <p class="eyebrow mb-2">{{ $local->format('D, j M Y') }} · {{ $workspace->timezone }}</p>
                <h1 class="mb-0 text-break">{{ $sample ? 'Sample overview' : $workspace->name }}</h1>
            </div>
            <a class="btn btn-outline-primary" href="{{ route('dashboard', $sample ? [] : ['sample'=>1]) }}">{{ $sample ? 'Exit sample' : 'Explore sample data' }}</a>
        </div>
        @if($sample)<div class="alert alert-info">Fictional invoices shown in {{ $workspace->currency }}. These figures are never saved.</div>@endif
        <div class="row g-3 mb-4">
            @foreach([['Outstanding','12,400','8 open invoices'],['Overdue','3,200','2 past due'],['Verified receipts','5,600','4 payments']] as [$label,$amount,$note])
                <div class="col-md-4">
                    <div class="panel h-100 p-4 {{ $loop->first ? 'featured' : '' }}">
                        <div>{{ $label }}</div>
                        <div class="fs-2 fw-bold mt-2"><small class="fs-6">{{ $workspace->currency }}</small> {{ $sample ? $amount : '—' }}</div>
                        <small>{{ $sample ? $note : 'No activity' }}</small>
                    </div>
                </div>
            @endforeach
        </div>
        <section class="panel p-4">
            <h2 class="h5 fw-bold">Payment follow-ups</h2>
            @if($sample)
                <p class="text-body-secondary small">Overdue invoices · Promises do not reduce the balance.</p>
                @foreach([['Northstar Studio','Payment promised','2,000'],['Atlas Works','Awaiting reply','1,200']] as [$name,$status,$balance])
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 border-top">
                        <strong>{{ $name }}</strong>
                        <span class="badge rounded-pill text-bg-light p-2">{{ $status }}</span>
                        <span>{{ $workspace->currency }} {{ $balance }}</span>
                    </div>
                @endforeach
            @else
                <div class="text-center py-5">
                    <svg width="84" height="84" viewBox="0 0 84 84" aria-hidden="true">
                        <circle cx="42" cy="42" r="42" fill="#eef0ff"/>
                        <g stroke="#5145d8" stroke-width="3" stroke-linecap="round">
                            <rect x="24" y="17" width="36" height="49" rx="6" fill="white"/>
                            <path d="M33 30h18m-18 9h12m-12 9h8"/>
                        </g>
                        <circle cx="57" cy="57" r="13" fill="#059669"/>
                        <path d="m51 57 4 4 8-9" fill="none" stroke="white" stroke-width="3"/>
                    </svg>
                    <h3 class="h5 mt-3">Your workspace is ready</h3>
                    <p class="text-body-secondary">No invoices yet. Explore a sample or review your business details.</p>
                    <a href="{{ $settings }}">Review business settings →</a>
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
