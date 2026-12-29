@extends('layouts.app')
@section('title','Super admin')
@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div><p class="eyebrow mb-1">SUPER ADMIN</p><h1>Platform overview</h1></div>
    <a class="btn btn-primary" href="{{ route('admin.users') }}">Users & security</a>
    <a class="btn border" href="{{ route('security') }}">My security</a>
    <a class="btn btn-outline-primary" href="{{ route('sales.index') }}">Sales pipeline</a>
    <a class="btn btn-primary" href="{{ route('admin.support') }}">Support desk</a>
    <a class="btn btn-outline-primary" href="{{ route('affiliates.admin') }}">Affiliate partners</a>
    <a class="btn border" href="{{ route('dashboard') }}">My workspace →</a>
</div>
<div class="row g-3 mb-4">
    @foreach(['Workspaces'=>$workspaces->total(),'Paid workspaces'=>$paid,'Free workspaces'=>$workspaces->total()-$paid,'Failed payment events'=>$failures] as $label=>$count)
        <div class="col-sm-6 col-lg-3"><div class="panel h-100 p-4 {{ $loop->first?'featured':'' }}">{{ $label }}<div class="fs-2 fw-bold">{{ number_format($count) }}</div></div></div>
    @endforeach
</div>
<section class="panel p-4 mb-4">
    <h2 class="h5">Operations</h2>
    <div class="d-flex flex-wrap gap-2 mb-4">
        @foreach($operations as $label=>$ok)
            <span class="badge {{ $ok?'text-bg-success':'text-bg-warning' }}">{{ $label }} · {{ $ok?'OK':'Check' }}</span>
        @endforeach
    </div>
    @if(config('operations.cache_seconds'))<small>Activation and revenue insights may be up to {{ config('operations.cache_seconds') }} seconds old.</small>@endif
    <h2 class="h5">Workspace activation</h2>
    <p class="small text-body-secondary">Seven-day activation measures workspaces with a first saved invoice within seven days of setup. Only workspaces at least seven days old enter the rate. Tour completions and invoice counts include all ages.</p>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Current industry</th><th>Workspaces</th><th>Tour completed</th><th>With invoices</th><th>Seven-day activation</th></tr></thead>
        <tbody>
        @foreach($activation as $label=>$counts)
            <tr><th>{{ $label }}</th><td>{{ $counts['total'] }}</td><td>{{ $counts['tour'] }}</td><td>{{ $counts['invoice'] }}</td>
                <td>{{ $counts['eligible'] ? round(100*$counts['activated']/$counts['eligible'],1).'% ('.$counts['activated'].' of '.$counts['eligible'].')' : 'No mature cohort' }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@include('admin-revenue')
<section class="panel p-4 mb-4">
    <h2 class="h5">Retention campaigns · {{ App\Services\Retention::live()?'Enabled':'Paused' }}</h2>
    @forelse($campaigns as $campaign)
        <p>{{ ucfirst($campaign->campaign) }} · {{ $campaign->total }} scheduled · {{ $campaign->sent }} sent · {{ $campaign->reviewed }} reviews · {{ $campaign->uncertain }} sending or uncertain</p>
    @empty<p>No campaigns yet.</p>@endforelse
    <p>Bonus WhatsApp credits granted · {{ number_format($bonuses) }}</p>
    <h3 class="h6">Cancellation feedback</h3>
    @forelse($reasons as $reason)<span class="me-3">{{ ucfirst($reason->cancel_reason) }} · {{ $reason->total }}</span>@empty No feedback yet. @endforelse
</section>
<section class="panel p-4 mb-4">
    <h2 class="h5">Gross subscription payments</h2>
    <p class="text-body-secondary small">All verified charges, grouped by currency. Refunds, fees and taxes are not deducted.</p>
    @forelse($revenue as $row)
        <div class="d-flex justify-content-between border-top py-2"><strong>{{ $row->currency }} {{ App\Services\Ledger::format($row->total,$row->currency) }}</strong><span>{{ $row->charges }} charges</span></div>
    @empty
        <p class="mb-0">No verified payments yet.</p>
    @endforelse
</section>
<section class="panel p-4">
    <h2 class="h5">Workspace directory</h2>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Workspace</th><th>Owner</th><th>Plan</th><th>Paid until (UTC)</th><th>Customers</th><th>Invoices</th></tr></thead>
            <tbody>
                @foreach($workspaces as $row)
                    <tr><td>{{ $row->name }}</td><td>{{ $row->email }}</td><td>{{ ucfirst($row->plan??'free') }} {{ ucfirst($row->provider??'') }}</td><td>{{ $row->paid_until??'—' }}</td><td>{{ $row->customers }}</td><td>{{ $row->invoices }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $workspaces->withQueryString()->links('pager') }}
</section>
<section class="panel p-4 mt-4">
<h2 class="h4">Activation and operations</h2>
<dl class="row">@foreach($metrics as $label=>$count)<dt class="col-9">{{ $label }}</dt><dd class="col-3">{{ number_format($count) }}</dd>@endforeach</dl>
<h2 class="h4">Open requests ({{ $requests->total() }})</h2>
@forelse($requests as $item)
<form class="border-top py-3 text-break" method="post" action="{{ route('admin.close',$item->id) }}">@csrf
<strong>#{{ $item->workspace_id }} {{ $item->name }} · {{ ucfirst($item->kind) }} {{ ucfirst($item->plan ?? '') }}</strong>
<p>{{ $item->message }}</p><button class="btn btn-sm btn-outline-primary">Mark reviewed</button></form>
@empty<p>All caught up.</p>@endforelse
{{ $requests->withQueryString()->links('pager') }}
</section>
<section class="panel p-4 mt-4">
<h2 class="h4">Prepaid credit sales</h2>
@forelse($creditRevenue as $sale)
<p>{{ ucfirst($sale->channel) }} · {{ $sale->purchases }} purchases · {{ number_format($sale->units) }} credits · <strong>{{ $sale->currency }} {{ App\Services\Ledger::format($sale->gross,$sale->currency) }}</strong> gross</p>
@empty<p>No paid packs yet.</p>@endforelse
<h3 class="h5">Unconfirmed usage over ten minutes old ({{ $holds->total() }})</h3>
@foreach($holds as $hold)
<form method="post" action="{{ route('credits.reconcile',$hold->id) }}" class="border-top py-3">@csrf
<p>Workspace #{{ $hold->workspace_id }} · {{ ucfirst($hold->channel) }} #{{ $hold->source_id }} · {{ $hold->created_at }} UTC</p>
<label class="d-block mb-2"><input type="checkbox" name="confirm" value="1" required> I verified the provider outcome.</label>
<button class="btn btn-outline-primary" name="decision" value="used">Accepted · use credit</button>
<button class="btn btn-outline-secondary" name="decision" value="released">Rejected · return credit</button>
</form>
@endforeach
{{ $holds->withQueryString()->links('pager') }}
</section>
@endsection
