@extends('layouts.workspace')
@section('title','Agency revenue')
@section('workspace')
@php
    $money=fn($amount,$code)=>$code.' '.App\Services\Regional::money($amount,$code);
@endphp
<div class="d-flex flex-wrap gap-2 align-items-center mb-4">
    <div class="me-auto"><p class="eyebrow mb-2">Billing home · {{ $today }}</p><h1>Agency revenue</h1></div>
    <a class="btn border" href="{{ route('agency') }}">Agency settings</a>
    <a class="btn btn-outline-primary" href="{{ route('agency.recurring') }}">Automatic payments</a>
    <a class="btn btn-primary" href="#agreements">Manage billing</a>
</div>
@foreach($recurring->keys()->merge($totals->keys())->unique() as $code)
    @php($stats=$totals->get($code))
    <div class="row g-3 mb-3">
        @foreach(['Monthly contracted'=>$recurring->get($code,0),'Collected'=>$stats['collected']??0,'After commission'=>$stats['net']??0] as $label=>$amount)
            <div class="col-md-4"><div class="panel p-3 h-100 {{ $loop->first?'featured':'' }}"><div>{{ $label }}</div><strong class="fs-4 text-break">{{ $money($amount,$code) }}</strong></div></div>
        @endforeach
    </div>
    @if($stats)
        <div class="panel p-3 mb-4">
            <div class="row g-3">
                @foreach(['Billed'=>'total','Outstanding'=>'due','Earned commission'=>'earned','Available'=>'available','Reserved'=>'reserved','Paid out'=>'paid_out'] as $label=>$key)
                    <div class="col-6 col-md-4 text-break"><small class="text-body-secondary">{{ $label }}</small><div class="fw-bold">{{ $money($stats[$key],$code) }}</div></div>
                @endforeach
            </div>
        </div>
    @endif
@endforeach
@if($months->isNotEmpty())
<section class="panel p-4 mb-4">
    <h2 class="h5">Billing trends</h2>
    <p class="small text-body-secondary">Latest six service months. Receipts are attributed to the invoice period. Net excludes earned commissions only.</p>
    <div class="table-responsive">
        <table class="table mb-0 text-nowrap">
            <thead><tr><th>Period</th><th>Billed</th><th>Collected</th><th>Commission</th><th>Net</th></tr></thead>
            <tbody>@foreach($months as $period=>$series) @foreach($series as $code=>$values)
                <tr><td>{{ $period }}</td>@foreach(['total','collected','earned','net'] as $key)<td>{{ $money($values[$key],$code) }}</td>@endforeach</tr>
            @endforeach @endforeach</tbody>
        </table>
    </div>
    <details class="mt-3">
        <summary class="fw-semibold">Reseller breakdown · all periods</summary>
        @foreach($resellers as $partner=>$series)
            @foreach($series as $code=>$values)
                <div class="py-2 border-top mt-2 text-break"><strong>{{ $partner }} · {{ $code }}</strong>
                    <div class="small">Earned {{ $money($values['earned'],$code) }} · Reserved {{ $money($values['reserved'],$code) }} · Paid {{ $money($values['paid_out'],$code) }} · Available {{ $money($values['available'],$code) }}</div>
                </div>
            @endforeach
        @endforeach
    </details>
</section>
@endif
<section id="agreements" class="panel p-4 mb-4">
    <h2 class="h5">Monthly agreements</h2>
    <p class="small text-body-secondary">Invoices are created in {{ $workspace->name }} on the scheduled date in {{ $workspace->timezone }}. Automatic payments require a separate customer mandate. No automatic email. Commission accrues on verified receipts only.</p>
    @if($customers->isEmpty())<a href="{{ route('customers') }}">Add a billing customer →</a>@endif
    @forelse($businesses->filter(fn($business)=>$business->agency_fee || isset($contracts[$business->id])) as $business)
        @php($contract=$contracts->get($business->id))
        <div class="border-top py-3 text-break">
            <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                <strong class="me-auto">{{ $business->name }}</strong>
                @if($business->agency_fee)<span>{{ $money($business->agency_fee,$business->fee_currency) }}/month</span>@endif
                <span class="badge {{ $contract?->enabled?'text-bg-success':'text-bg-light' }}">{{ $contract?->enabled?'Active':($contract?'Paused':'Not enabled') }}</span>
            </div>
            @if($contract?->issue)<div class="alert alert-warning">{{ $contract->issue }}</div>@endif
            @if($contract?->enabled)
                <p class="small">Bill {{ $customers[$contract->customer_id]->name }} · {{ $money($contract->fee,$contract->currency) }} · Next {{ $contract->next_on }} · {{ $contract->terms }} days to pay · {{ $contract->reseller }} at {{ $contract->basis/100 }}%</p>
                <form method="post" class="d-flex gap-2 flex-wrap" action="{{ route('agency.manage',$contract->id) }}">@csrf
                    @if($contract->next_on<=$today)<button class="btn btn-primary" name="action" value="issue">Issue due invoice</button>@endif
                    <button class="btn border" name="action" value="pause">Pause billing</button>
                </form>
            @elseif($business->agency_fee && $customers->isNotEmpty())
                <details>
                    <summary>Set monthly terms</summary>
                    <form class="row g-3 mt-1" method="post" action="{{ route('agency.contract') }}">
                        @csrf
                        <input type="hidden" name="business_id" value="{{ $business->id }}">
                        <input type="hidden" name="fee" value="{{ $business->agency_fee }}">
                        <input type="hidden" name="currency" value="{{ $business->fee_currency }}">
                        <label class="col-md-6">Customer in billing home<select class="form-select" name="customer_id" required>
                            <option value="">Choose customer</option>
                            @foreach($customers as $contact)<option value="{{ $contact->id }}">{{ $contact->name }} · #{{ $contact->id }}</option>@endforeach
                        </select></label>
                        <label class="col-md-3">First invoice<input class="form-control" type="date" name="start" min="{{ $today }}" value="{{ $today }}" required></label>
                        <label class="col-md-3">Days to pay<input class="form-control" name="terms" type="number" min="0" max="90" value="14" required></label>
                        <label class="col-md-6">Reseller code<input class="form-control" name="reseller" required maxlength="64" pattern="[A-Za-z0-9_\-]+" placeholder="Partner ID or DIRECT"></label>
                        <label class="col-md-6">Commission %<input class="form-control" type="number" min="0" max="100" step="0.01" name="percent" value="0" required></label>
                        <label><input class="form-check-input" type="checkbox" name="confirm" value="1" required> I verified the fee, customer and recurring invoice authorization.</label>
                        <div><button class="btn btn-primary">Enable monthly billing</button></div>
                    </form>
                </details>
            @endif
        </div>
    @empty
        <a href="{{ route('agency') }}">Set a monthly client fee in Agency settings →</a>
    @endforelse
</section>
<section class="panel p-4 mb-4">
    <h2 class="h5">Commission ledger</h2>
    @forelse($cycles as $row)
        <div class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <a class="fw-bold me-auto" href="{{ route('invoices.show',$row->invoice_id) }}">{{ $row->number }} · {{ $businesses[$row->business_id]->name }}</a>
                <strong>{{ $row->reseller }} · {{ $row->basis/100 }}%</strong>
            </div>
            @if($row->held || $row->reversed)<a href="{{ route('review') }}">Payment review · {{ $row->held?'Commission on hold':'Adjusted for reversals' }}</a>@endif
            <p class="small mt-2">Collected {{ $money($row->collected,$row->currency) }} · Earned {{ $money($row->earned,$row->currency) }} · Available {{ $money($row->available,$row->currency) }}</p>
            @if($row->available>0)
                <form method="post" action="{{ route('agency.approve',$row->id) }}" class="d-flex gap-2 flex-wrap align-items-center">
                    @csrf
                    <input name="expected" type="hidden" value="{{ $row->available }}">
                    <select name="method" class="form-select w-auto" aria-label="Payment method">
                        <option value="manual">External payment</option>
                        @if(App\Services\ResellerPayout::destination($workspace->id,$row->reseller,$row->currency))<option value="razorpayx">RazorpayX</option>@endif
                    </select>
                    <label><input type="checkbox" name="confirm" value="1" required> Verify amount</label>
                    <button class="btn btn-outline-primary">Approve payout</button>
                </form>
            @endif
        </div>
    @empty<p>No service invoices yet.</p>@endforelse
    {{ $cycles->links('pagination::bootstrap-5') }}
</section>
<section class="panel p-4">
    <h2 class="h5">Payout history</h2>
    @forelse($payouts as $transfer)
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <strong class="me-auto">{{ $transfer->reseller }} · {{ $money($transfer->amount,$transfer->currency) }}</strong>
                <span class="badge text-bg-light">{{ ucfirst($transfer->state) }}</span>
            </div>
            <div class="small my-2">{{ $transfer->number }} · {{ $transfer->updated_at }} UTC · {{ $transfer->method }} · {{ $transfer->proof??$transfer->provider_id??$transfer->reference }}</div>
            @if($transfer->state==='approved' || ($transfer->method==='razorpayx' && in_array($transfer->state,['processing','unknown','paid'])))
            <form class="d-flex gap-2 flex-wrap align-items-center" method="post" action="{{ route('agency.payout',$transfer->id) }}">
                @csrf
                @if($transfer->method==='manual')
                    <label>External transfer reference<input class="form-control" name="proof" maxlength="80" minlength="4" required></label>
                    <label><input type="checkbox" name="confirm" value="1" required> I verified payment</label>
                    <button name="action" class="btn btn-primary" value="record">Record payment</button>
                @elseif($transfer->state==='approved')
                    <label><input type="checkbox" name="confirm" value="1" required> Authorize real funds to {{ $transfer->destination }}</label>
                    <button name="action" class="btn btn-danger" value="send">Send via RazorpayX</button>
                @else
                    @if(!$transfer->provider_id)<label>Reconcile with provider ID<input class="form-control" name="proof" placeholder="pout_…" required></label>@endif
                    <input type="hidden" name="confirm" value="1">
                    <button name="action" class="btn border" value="check">Check provider status</button>
                @endif
            </form>
            @if($transfer->state==='approved')<form method="post" class="mt-2" action="{{ route('agency.payout',$transfer->id) }}">@csrf<input type="hidden" name="confirm" value="1"><button class="btn btn-sm border" name="action" value="cancel">Cancel reservation</button></form>@endif
            @endif
        </article>
    @empty<p>No payouts yet.</p>@endforelse
    {{ $payouts->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
