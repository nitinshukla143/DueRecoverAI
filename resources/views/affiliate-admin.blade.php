@extends('layouts.app')
@section('title','Affiliate partners')
@section('content')
<a href="{{ route('admin') }}">← Platform overview</a>
<h1 class="mt-3">Affiliate partners</h1>
<section class="panel p-4 mb-4">
    <h2 class="h4">Applications and rates</h2>
    <p>Enter basis points for future signups. 1,000 means 10%. Existing signups retain their rate. A different administrator must manage your own account.</p>
    @forelse($partners as $partner)
        <form class="border-top py-3 d-flex flex-wrap gap-3 align-items-end" method="post" action="{{ route('affiliates.manage',$partner->id) }}">@csrf
            <div class="me-auto text-break"><strong>#{{ $partner->id }} · {{ $partner->name }}</strong> · {{ ucfirst($partner->status) }}<br>{{ $partner->email }} · {{ $partner->visits }} visits · {{ $partner->signups??0 }} signups · {{ $partner->conversions??0 }} paid</div>
            <label>Rate in basis points<input class="form-control" type="number" name="rate" min="1" max="10000" value="{{ $partner->rate_bps ?: '' }}"></label>
            <button class="btn btn-primary" name="status" value="active">{{ $partner->status==='active'?'Update rate':'Activate' }}</button>
            @if($partner->status!=='suspended')<button class="btn btn-outline-danger" name="status" value="suspended">Suspend</button>@endif
        </form>
    @empty<p>No applications yet.</p>@endforelse
    {{ $partners->withQueryString()->links('pager') }}
</section>
<section class="panel p-4 mb-4">
    <h2 class="h4">Payout review</h2>
    @foreach($totals as $total)
        <p><strong>{{ $total->currency }}</strong> · First payments {{ App\Services\Ledger::format($total->sales,$total->currency) }} · Outstanding {{ App\Services\Ledger::format($total->outstanding,$total->currency) }} · Paid {{ App\Services\Ledger::format($total->paid,$total->currency) }}</p>
    @endforeach
    <p>Check identity, the original charge, refunds and disputes. Approval does not transfer money. Record a unique reference only after confirming an external transfer. Never enter bank details.</p>
    @forelse($payments as $item)
        <div class="border-top py-3 text-break">
            <strong>Commission #{{ $item->id }} · Partner #{{ $item->affiliate_id }} · {{ ucfirst($item->status) }}</strong>
            <p>Billing event #{{ $item->event_id }} · {{ $item->payment_reference }} · {{ $item->currency }} {{ App\Services\Ledger::format($item->gross,$item->currency) }} × {{ $item->rate_bps/100 }}% = {{ $item->currency }} {{ App\Services\Ledger::format($item->commission,$item->currency) }} · Eligible {{ $item->available_at }} UTC {{ $item->transfer_reference }}</p>
            @if(!in_array($item->status,['paid','void']))
            <form class="d-flex flex-wrap gap-2 align-items-end" method="post" action="{{ route('affiliates.settle',$item->id) }}">@csrf
                <label><input type="checkbox" required name="confirm" value="1"> I verified this action</label>
                @if($item->status==='requested')<button class="btn btn-primary" name="action" value="approved">Approve</button>@endif
                @if($item->status==='approved')
                    <label>Transfer reference<input class="form-control" name="proof" maxlength="80"></label>
                    <button class="btn btn-primary" name="action" value="paid">Record payment</button>
                @endif
                <label>Reason for voiding<input class="form-control" name="reason" maxlength="200"></label>
                <button class="btn btn-outline-danger" name="action" value="void">Void</button>
            </form>
            @endif
        </div>
    @empty<p>No commissions yet.</p>@endforelse
    {{ $payments->withQueryString()->links('pager') }}
</section>
<section class="panel p-4">
    <h2 class="h4">Action history</h2>
    @foreach($actions as $action)
        <p class="border-top pt-2 text-break">{{ $action->created_at }} UTC · User #{{ $action->actor_id }} · Partner #{{ $action->affiliate_id }} @if($action->referral_id) · Commission #{{ $action->referral_id }} @endif · {{ ucfirst($action->action) }} {{ $action->reason }}</p>
    @endforeach
    {{ $actions->withQueryString()->links('pager') }}
</section>
@endsection
