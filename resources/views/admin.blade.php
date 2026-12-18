@extends('layouts.app')
@section('title','Super admin')
@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div><p class="eyebrow mb-1">SUPER ADMIN</p><h1>Platform overview</h1></div>
    <a class="btn border" href="{{ route('dashboard') }}">My workspace →</a>
</div>
<div class="row g-3 mb-4">
    @foreach(['Workspaces'=>$workspaces->total(),'Paid workspaces'=>$paid,'Free workspaces'=>$workspaces->total()-$paid,'Failed payment events'=>$failures] as $label=>$count)
        <div class="col-sm-6 col-lg-3"><div class="panel h-100 p-4 {{ $loop->first?'featured':'' }}">{{ $label }}<div class="fs-2 fw-bold">{{ number_format($count) }}</div></div></div>
    @endforeach
</div>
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
    {{ $workspaces->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
