@extends('layouts.workspace')
@section('title','Automatic payments')
@section('workspace')
<div class="d-flex align-items-center flex-wrap gap-3 mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Agency revenue · {{ $workspace->timezone }}</p><h1 class="mb-0">Automatic payments</h1></div>
    <a href="{{ route('agency.revenue') }}" class="btn border">Agency revenue</a>
</div>
<section class="panel p-4 mb-4">
    <h2 class="h5">Customer mandates</h2>
    <p class="small text-body-secondary">Share a service invoice payment link so the customer can authorize future monthly payments. Revoking permission leaves the invoice schedule in place.</p>
    @forelse($mandates as $row)
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <strong class="me-auto">{{ $row->name }} · {{ $row->currency }} {{ App\Services\Regional::money($row->amount,$row->currency) }}/month</strong>
                <span>{{ ucfirst($row->provider) }}</span>
                <span class="badge {{ $row->state==='active'?'text-bg-success':'text-bg-light' }}">{{ ucfirst($row->state) }}</span>
            </div>
            @if($row->accepted_at)<div class="small mt-2">Authorized {{ $row->accepted_at }} UTC</div>@endif
            @if($row->reason)<div class="small">{{ $row->reason }}</div>@endif
            @if(in_array($row->state,['active','pending']))
                <p class="small text-body-secondary">Next invoice · {{ $row->next_on }}</p>
                <form class="d-flex flex-wrap gap-2 align-items-center" action="{{ route('agency.stop',$row->id) }}" method="post">
                    @csrf @method('DELETE')
                    <label><input class="form-check-input" type="checkbox" name="confirm" value="1" required> Stop future charges</label>
                    <button class="btn btn-sm btn-outline-danger">Revoke mandate</button>
                </form>
            @endif
        </article>
    @empty
        <p class="mb-0">No mandates yet.</p>
    @endforelse
    {{ $mandates->links('pagination::simple-bootstrap-5') }}
</section>
<section class="panel p-4">
    <h2 class="h5">Collection history</h2>
    <p class="small text-body-secondary">Insufficient funds may trigger two retries. Check uncertain outcomes with Stripe before taking another payment.</p>
    @forelse($charges as $row)
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <a href="{{ route('invoices.show',$row->invoice_id) }}" class="fw-semibold me-auto">{{ $row->number }}</a>
                <strong>{{ $row->currency }} {{ App\Services\Regional::money($row->total,$row->currency) }}</strong>
                <span class="badge text-bg-light">{{ ucfirst($row->state) }}</span>
            </div>
            <div class="small mt-2">Attempts · {{ $row->attempts }} / 3 @if($row->next_at) · Next {{ $row->next_at }} UTC @endif</div>
            @if($row->reason)<p>{{ $row->reason }}</p>@endif
            @if($row->intent && in_array($row->state,['processing','unknown']))
                <form method="post" action="{{ route('agency.refresh',$row->id) }}">@csrf<button class="btn btn-outline-primary mt-2">Check Stripe status</button></form>
            @endif
        </article>
    @empty
        <p class="mb-0">New eligible invoices will appear here after authorization.</p>
    @endforelse
    {{ $charges->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
