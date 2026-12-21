@extends('layouts.workspace')
@section('title', 'Overview')
@section('workspace')
@php($sample = request()->boolean('sample'))
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <p class="eyebrow mb-2">{{ App\Services\Regional::date($today) }} · {{ $workspace->timezone }}</p>
        <h1 class="mb-0 text-break">{{ $sample ? 'Sample overview' : $workspace->name }}</h1>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('dashboard', $sample ? [] : ['sample'=>1]) }}">{{ __($sample ? 'Exit sample' : 'Explore sample data') }}</a>
</div>
@if($sample)<div class="alert alert-info">Fictional invoices shown in {{ $workspace->currency }}. These figures are never saved.</div>@endif
@if(!$sample)
    <div class="overview-tools mb-4">
        <a class="btn btn-primary" href="{{ route('invoices.create') }}">+ {{ __('New invoice') }}</a>
        <a class="btn border" href="{{ route('customers') }}">{{ __('Add customer') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('copilot') }}">{{ __('Financial copilot') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('intelligence') }}">{{ __('Collection priorities') }}</a>
        <a class="btn border" href="{{ route('command') }}">{{ __('Command Center') }}</a>
        <a class="btn border" href="{{ route('analytics') }}">{{ __('View analytics') }} →</a>
    </div>
    @foreach($stats as $stat)
        <div class="row g-3 mb-4">
            @foreach([['Outstanding',$stat->outstanding,$stat->open_count.' '.__('open')],['Overdue',$stat->overdue,$stat->late_count.' '.__('past due')],['Verified receipts',$stat->paid,$stat->receipts.' '.__(Str::plural('payment',(int)$stat->receipts))]] as [$label,$amount,$note])
                <div class="col-md-4">
                    <div class="panel overview-total h-100 p-3 {{ $loop->first ? 'featured' : '' }}">
                        <div>{{ __($label) }}</div>
                        <div class="fs-4 fw-bold text-break my-2 amount">{{ $stat->currency }} {{ App\Services\Regional::money($amount,$stat->currency) }}</div>
                        <small>{{ $note }}</small>
                        @if($label === 'Outstanding' && $stat->outstanding > 0)
                            <div class="mt-2 small">
                                <progress class="w-100" aria-label="Overdue share of outstanding balance" value="{{ $stat->overdue }}" max="{{ $stat->outstanding }}"></progress>
                                {{ number_format(100 * $stat->overdue / $stat->outstanding, 1) }}% {{ __("overdue") }}
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($stat->late_count)
            <details class="panel p-3 mb-4">
                <summary class="fw-semibold">{{ __('Overdue balances by age') }} · {{ $stat->currency }}</summary>
                <div class="row gy-2 mt-1">
                    @foreach(['1–30 days'=>$stat->recent,'31–60 days'=>$stat->middle,'61+ days'=>$stat->oldest] as $age=>$value)
                        <div class="col-sm-4">{{ $age }}<br><strong>{{ App\Services\Regional::money($value,$stat->currency) }}</strong></div>
                    @endforeach
                </div>
            </details>
        @endif
    @endforeach
    @if($cashAlerts)
        <a class="alert alert-warning d-block" href="{{ route('cash.plan') }}">{{ $workspace->currency }} · {{ $cashAlerts[0] }} View cash plan →</a>
    @endif
    @foreach($stats as $risk)
        @if($risk->middle || $risk->oldest)
            <a class="alert alert-warning d-block" href="{{ route('copilot',['currency'=>$risk->currency]) }}">{{ $risk->currency }} {{ App\Services\Regional::money($risk->middle+$risk->oldest,$risk->currency) }} · {{ __('Over 30 days overdue') }} →</a>
        @endif
    @endforeach
    @if($voiceReviews)
        <a class="alert alert-warning d-block" href="{{ route('voice',['review'=>1]) }}">{{ $voiceReviews }} · Voice calls awaiting human review →</a>
    @endif
    @if($latePlans)
        <a class="alert alert-warning d-block" href="{{ route('negotiations',['filter'=>'missed']) }}">{{ $latePlans }} {{ Str::plural('plan',$latePlans) }} with missed installments →</a>
    @endif
    @if($requests)
        <a class="alert alert-info d-block" href="{{ route('negotiations',['filter'=>'requested']) }}">{{ $requests }} payment {{ Str::plural('request',$requests) }} awaiting review →</a>
    @endif
    @if($alerts->waiting)
        <a class="alert alert-warning d-block" href="{{ route('team.board',[$workspace->id,'filter'=>'escalated']) }}">{{ $alerts->waiting }} {{ __('awaiting escalation review') }} · {{ $alerts->late }} {{ __('past deadline') }} →</a>
    @endif
    @if($recovery->awaiting || $recovery->disputes || $recovery->missed)
        <a href="{{ route('recovery') }}" class="panel d-flex align-items-center gap-3 flex-wrap p-3 mb-4 text-decoration-none">
            <strong class="me-auto">{{ __('Recovery review') }} →</strong>
            <span class="text-body">{{ $recovery->awaiting }} {{ __('pending') }}</span>
            @if($recovery->missed)<span class="text-danger">{{ $recovery->missed }} {{ __('missed') }}</span>@endif
            <span class="text-body">{{ $recovery->disputes }} {{ __(Str::plural('dispute flag', (int) $recovery->disputes)) }}</span>
        </a>
    @endif
    @if($stats->contains(fn($row)=>$row->currency!==$workspace->currency))
        <section class="panel p-3 mb-4">
            <h2 class="h5">{{ __('Estimated outstanding') }} · {{ $workspace->currency }}</h2>
            @foreach($stats as $row)
                @php($fx=$rates->get($row->currency))
                <div class="d-flex gap-2 justify-content-between flex-wrap border-top py-2">
                    <span>{{ $row->currency }} {{ App\Services\Regional::money($row->outstanding,$row->currency) }}</span>
                    @if($row->currency===$workspace->currency)
                        <span>{{ __('Base currency') }}</span>
                    @elseif($fx)
                        <strong>≈ {{ $workspace->currency }} {{ App\Services\Regional::money(App\Services\Regional::convert($row->outstanding,$row->currency,$workspace->currency,(string)$fx->rate),$workspace->currency) }} · {{ App\Services\Regional::date($fx->effective_on) }}</strong>
                    @else
                        <a href="{{ route('regional') }}">{{ __('Add exchange rate') }}</a>
                    @endif
                </div>
            @endforeach
            <a href="{{ route('regional') }}">{{ __('Exchange rates') }}</a>
        </section>
    @endif
@endif
@if($sample || $stats->isEmpty())
<div class="row g-3 mb-4">
    @foreach([['Outstanding','12,400','8 open invoices'],['Overdue','3,200','2 past due'],['Verified receipts','5,600','4 payments']] as [$label,$amount,$note])
        <div class="col-md-4">
            <div class="panel h-100 p-4 {{ $loop->first ? 'featured' : '' }}">
                <div>{{ __($label) }}</div>
                <div class="fs-2 fw-bold mt-2"><small class="fs-6">{{ $workspace->currency }}</small> {{ $sample ? $amount : '—' }}</div>
                <small>{{ $sample ? $note : 'No activity' }}</small>
            </div>
        </div>
    @endforeach
</div>
@endif
<section class="panel p-4">
    <h2 class="h5 fw-bold">{{ __('Payment follow-ups') }}</h2>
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
        <p class="text-body-secondary">{{ __('Open invoices by earliest due date') }}</p>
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
