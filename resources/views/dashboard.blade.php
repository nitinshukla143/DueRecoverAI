@extends('layouts.workspace')
@section('title', 'Overview')
@section('workspace')
@php($sample = request()->boolean('sample'))
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <p class="eyebrow mb-2">{{ now($workspace->timezone)->format('D, j M Y') }} · {{ $workspace->timezone }}</p>
        <h1 class="mb-0 text-break">{{ $sample ? 'Sample overview' : $workspace->name }}</h1>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('dashboard', $sample ? [] : ['sample'=>1]) }}">{{ $sample ? 'Exit sample' : 'Explore sample data' }}</a>
</div>
@if($sample)<div class="alert alert-info">Fictional invoices shown in {{ $workspace->currency }}. These figures are never saved.</div>@endif
@if(!$sample)
    <div class="d-flex flex-wrap gap-2 mb-4">
        <a class="btn btn-primary" href="{{ route('invoices.create') }}">+ New invoice</a>
        <a class="btn border" href="{{ route('customers') }}">Add customer</a>
        <a class="btn btn-outline-primary" href="{{ route('intelligence') }}">Collection priorities</a>
        <a class="btn border" href="{{ route('analytics') }}">View analytics →</a>
    </div>
    @if($latePlans)
        <a class="alert alert-warning d-block" href="{{ route('negotiations',['filter'=>'missed']) }}">{{ $latePlans }} {{ Str::plural('plan',$latePlans) }} with missed installments →</a>
    @endif
    @if($requests)
        <a class="alert alert-info d-block" href="{{ route('negotiations',['filter'=>'requested']) }}">{{ $requests }} payment {{ Str::plural('request',$requests) }} awaiting review →</a>
    @endif
    @if($alerts->waiting)
        <a class="alert alert-warning d-block" href="{{ route('team.board',[$workspace->id,'filter'=>'escalated']) }}">{{ $alerts->waiting }} awaiting escalation review · {{ $alerts->late }} past deadline →</a>
    @endif
    @if($recovery->awaiting || $recovery->disputes || $recovery->missed)
        <a href="{{ route('recovery') }}" class="panel d-flex align-items-center gap-3 flex-wrap p-3 mb-4 text-decoration-none">
            <strong class="me-auto">Recovery review →</strong>
            <span class="text-body">{{ $recovery->awaiting }} pending</span>
            @if($recovery->missed)<span class="text-danger">{{ $recovery->missed }} missed</span>@endif
            <span class="text-body">{{ $recovery->disputes }} {{ Str::plural('dispute flag', (int) $recovery->disputes) }}</span>
        </a>
    @endif
    @foreach($stats as $stat)
        <div class="row g-3 mb-4">
            @foreach([['Outstanding',$stat->outstanding,$stat->open_count.' open'],['Overdue',$stat->overdue,$stat->late_count.' past due'],['Verified receipts',$stat->paid,$stat->receipts.' '.Str::plural('payment',(int)$stat->receipts)]] as [$label,$amount,$note])
                <div class="col-md-4">
                    <div class="panel h-100 p-3 {{ $loop->first ? 'featured' : '' }}">
                        <div>{{ $label }}</div>
                        <div class="fs-4 fw-bold text-break my-2">{{ $stat->currency }} {{ App\Services\Ledger::format($amount,$stat->currency) }}</div>
                        <small>{{ $note }}</small>
                        @if($label === 'Outstanding' && $stat->outstanding > 0)
                            <div class="mt-2 small">
                                <progress class="w-100" aria-label="Overdue share of outstanding balance" value="{{ $stat->overdue }}" max="{{ $stat->outstanding }}"></progress>
                                {{ number_format(100 * $stat->overdue / $stat->outstanding, 1) }}% overdue
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($stat->late_count)
            <details class="panel p-3 mb-4">
                <summary class="fw-semibold">Overdue balances by age · {{ $stat->currency }}</summary>
                <div class="row gy-2 mt-1">
                    @foreach(['1–30 days'=>$stat->recent,'31–60 days'=>$stat->middle,'61+ days'=>$stat->oldest] as $age=>$value)
                        <div class="col-sm-4">{{ $age }}<br><strong>{{ App\Services\Ledger::format($value,$stat->currency) }}</strong></div>
                    @endforeach
                </div>
            </details>
        @endif
    @endforeach
@endif
@if($sample || $stats->isEmpty())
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
@endif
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
    @elseif($stats->isNotEmpty())
        <p class="text-body-secondary">Open invoices by earliest due date</p>
        @forelse($pending as $invoice)
            @include('invoice-row')
        @empty
            <p>All invoices have been paid.</p>
        @endforelse
    @else
        <p class="mt-3">Create your first customer and invoice, or import your existing invoices.</p>
        <a href="{{ route('imports') }}">Import CSV or Excel →</a>
    @endif
</section>
@endsection
