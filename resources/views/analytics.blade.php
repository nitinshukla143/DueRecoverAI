@extends('layouts.workspace')
@section('title','Analytics')
@section('workspace')
@php
    $money = fn($value) => App\Services\Ledger::format($value,$currency);
    $filters = compact('currency','months','days');
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-2">RECEIVABLES · {{ $today }}</p>
        <h1>Analytics</h1>
    </div>
    @if($customers)
        <a class="btn border" href="{{ route('analytics.export',['format'=>'pdf']+$filters) }}">↓ PDF</a>
        <a class="btn btn-primary" href="{{ route('analytics.export',['format'=>'xlsx']+$filters) }}">↓ Excel</a>
    @endif
</div>
@if($customers || $exports->total())
<section class="panel p-3 mb-3">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <h2 class="h6 fw-semibold mb-0 me-auto">Background reports</h2>
        @if($customers)
        <form method="post" action="{{ route('analytics.queue') }}" class="d-flex gap-2">@csrf
            @foreach($filters as $name=>$value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <button class="btn btn-sm btn-outline-primary" name="format" value="pdf">Queue PDF</button>
            <button class="btn btn-sm btn-outline-primary" name="format" value="xlsx">Queue Excel</button>
        </form>
        @endif
    </div>
    <p class="small text-body-secondary mt-2 mb-0">Uses the applied filters and data when the job runs. Available for 24 hours from request. <a href="{{ route('analytics',$filters) }}">Refresh</a></p>
    @foreach($exports as $export)
        <div class="d-flex gap-2 justify-content-between align-items-center flex-wrap small border-top mt-2 pt-2">
            <span>{{ $export->created_at }} UTC · {{ $export->currency }} · {{ $export->months }} months · {{ $export->days }} days · {{ strtoupper($export->format) }}</span>
            @if($export->status==='ready')
                <a href="{{ route('analytics.download',$export->reference) }}">Download {{ strtoupper($export->format) }}</a>
            @else
                <span>{{ ucfirst($export->status) }}</span>
            @endif
        </div>
    @endforeach
    {{ $exports->withQueryString()->links('pager') }}
</section>
@endif
@if(!$customers)
    <section class="panel p-4"><h2 class="h5">Your first report starts with an invoice</h2>
        <p>Add an invoice or import your existing receivables to see trends and expected collections.</p>
        <a href="{{ route('invoices.create') }}">New invoice</a> · <a href="{{ route('imports') }}">Import invoices</a>
    </section>
@else
<form class="panel p-3 mb-3 d-flex flex-wrap align-items-end gap-3" action="{{ route('analytics') }}">
    @foreach(['currency'=>['Currency',$currencies,''],'months'=>['Activity',[3,6,12],' months'],'days'=>['Forecast',[30,60,90],' days']] as $key=>[$title,$choices,$unit])
        <label class="flex-grow-1">{{ $title }}
            <select class="form-select" name="{{ $key }}">
                @foreach($choices as $option)<option value="{{ $option }}" @selected($filters[$key]===$option)>{{ $option.$unit }}</option>@endforeach
            </select>
        </label>
    @endforeach
    <button class="btn btn-outline-primary py-2 mb-1">Update report</button>
</form>
<div class="row g-3 mb-3">
    @foreach(['outstanding'=>'Outstanding','overdue'=>'Overdue','received'=>'Received · '.$months.' mo','forecast'=>'Forecast · '.$days.' days'] as $key=>$label)
        <div class="col-sm-6 col-xl-3">
            <div class="panel p-3 h-100 {{ $key==='forecast'?'featured':'' }}">
                <small>{{ $label }}</small>
                <div class="fs-5 fw-bold text-break mt-2">{{ $currency }} {{ $money($totals[$key]) }}</div>
            </div>
        </div>
    @endforeach
</div>
<div class="row g-3 mb-3" id="analytics" data-scale="{{ $scale }}" data-currency="{{ $currency }}">
    @foreach(['Monthly activity'=>'Invoiced and received','Ageing'=>'Outstanding by age','Weekly forecast'=>'Expected cash inflows'] as $key=>$heading)
        <section class="{{ $key==='Weekly forecast' ? 'col-12' : 'col-xl-6' }}">
            <div class="panel p-4 h-100">
                <h2 class="h5 fw-bold">{{ $heading }}</h2>
                <p class="small text-body-secondary">{{ match($key) {
                    'Monthly activity'=>'Calendar months through '.$today,
                    'Ageing'=>'Days past due · '.$currency,
                    default=>'Weekly estimates through '.$end.' · '.$currency,
                } }}</p>
                <div style="height:240px;position:relative">
                    <canvas data-report="{{ json_encode($tables[$key]) }}" data-kind="{{ $key }}" role="img" aria-label="{{ $heading }}. Data table follows."></canvas>
                </div>
                <details class="mt-3">
                    <summary class="small">View figures</summary>
                    <div class="table-responsive">
                        <table class="table table-sm small mt-2">
                            @foreach($tables[$key] as $index=>$row)
                                <tr>@foreach($row as $cell)
                                    @if(!$index)<th>{{ $cell }}</th>
                                    @else<td>{{ $loop->first ? $cell : $money($cell) }}</td>@endif
                                @endforeach</tr>
                            @endforeach
                        </table>
                    </div>
                </details>
                @if($key==='Weekly forecast')
                    <p class="small mt-3">Excluded from this horizon</p>
                    <div class="row g-2">
                        @foreach(['held'=>'Dispute hold','undated'=>'Past expected date','later'=>'Beyond horizon'] as $metric=>$title)
                            <div class="col-sm-4"><div class="bg-body-tertiary p-3 rounded-3"><small>{{ $title }}</small><strong class="d-block text-break">{{ $currency }} {{ $money($totals[$metric]) }}</strong></div></div>
                        @endforeach
                    </div>
                    <p class="small text-body-secondary mt-3 mb-0">Confirmed promises take priority. Other balances use the due date plus the customer’s median delay after three settled invoices. Estimates cover invoice receipts only.</p>
                @endif
            </div>
        </section>
    @endforeach
</div>
<section class="panel p-4">
    <h2 class="h5 fw-bold">Customer payment scores</h2>
    <p class="small text-body-secondary">Share of eligible invoices paid in full by their due date, out of 100. Includes all elapsed due dates in {{ $currency }} except active disputes. A dash means insufficient history.</p>
    <div class="table-responsive">
        <table class="table align-middle score-table">
            <thead><tr><th>Customer</th><th>Open</th><th>Overdue</th><th>On time</th><th>Score</th><th>Median delay</th></tr></thead>
            <tbody>
                @foreach($scoreRows as $customer)
                    <tr>
                        <th class="text-break">{{ $customer['name'] }}</th>
                        <td data-label="Open">{{ $money($customer['balance']) }}</td><td data-label="Overdue">{{ $money($customer['overdue']) }}</td>
                        <td data-label="On time">{{ $customer['onTime'] }} / {{ $customer['eligible'] }}</td>
                        <td data-label="Score"><strong>{{ $customer['score'] ?? '—' }}</strong></td>
                        <td data-label="Median delay">{{ $customer['delay']===null?'—':$customer['delay'].' d' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $scoreRows->withQueryString()->links('pager') }}
</section>
@endif
@endsection
