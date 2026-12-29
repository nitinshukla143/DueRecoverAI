@extends('layouts.workspace')
@section('title','Affiliates')
@section('workspace')
<p class="eyebrow">PARTNER PROGRAM</p>
<h1>Affiliate referrals</h1>
<p>Earn once on each referred account’s first qualifying subscription payment. This program follows your account across workspaces.</p>
@if(!$partner)
    <form class="panel p-4" method="post" action="{{ route('affiliates.apply') }}">@csrf
        <h2 class="h4">Apply to become a partner</h2>
        <p>After approval, check your rate here before sharing your link. Commissions are held for 30 days. Both accounts must verify their email before payout.</p>
        <label class="d-block mb-3"><input type="checkbox" name="confirm" value="1" required> I will disclose my commission and avoid self-referrals and unsolicited messages.</label>
        <button class="btn btn-primary">Apply for review</button>
    </form>
@else
    @if($partner->status==='active')
        <section class="panel p-4 mb-3">
            <h2 class="h5">Your referral link · {{ $partner->rate_bps/100 }}% for new signups</h2>
            <label class="w-100">Share this address with a commission disclosure
                <input class="form-control mt-2" readonly value="{{ route('register',['ref'=>$partner->code]) }}">
            </label>
            <p class="small mt-2 mb-0">Registration must use the same browser session within seven days. The latest valid partner link gets credit.</p>
        </section>
    @else
        <p class="alert alert-info">Partner account · {{ ucfirst($partner->status) }}. Sharing and payouts require active status.</p>
    @endif
    <div class="row g-3 mb-3">
        @foreach(['Link visits'=>$partner->visits,'Signups'=>$signups,'Paid conversions'=>$converted,'Signup to paid'=>$signups?round(100*$converted/$signups,1).'%':'—'] as $label=>$value)
            <div class="col-6 col-lg-3"><div class="panel p-3 h-100">{{ $label }}<strong class="fs-4 d-block">{{ $value }}</strong></div></div>
        @endforeach
    </div>
    <section class="panel p-4">
        <h2 class="h4">Commissions</h2>
        @foreach($totals as $total)
        <p><strong>{{ $total->currency }}</strong> · Outstanding {{ App\Services\Ledger::format($total->outstanding,$total->currency) }} · Paid {{ App\Services\Ledger::format($total->paid,$total->currency) }}</p>
        @endforeach
        <p class="small">Outstanding includes held, requested and approved amounts. Request each payout after its 30-day hold. Transfers are reviewed and completed manually.</p>
        @forelse($entries as $entry)
            <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center border-top py-3">
                <span>#{{ $entry->id }} · {{ $entry->rate_bps/100 }}% · {{ $entry->currency }} {{ App\Services\Ledger::format($entry->commission,$entry->currency) }}</span>
                @if($entry->status==='held' && $entry->available_at<=now()->toDateTimeString() && $partner->status==='active')
                    <form method="post" action="{{ route('affiliates.request',$entry->id) }}">@csrf<button class="btn btn-sm btn-primary">Request payout</button></form>
                @else
                    <span>{{ ucfirst($entry->status) }} @if($entry->status==='held') · release date {{ $entry->available_at }} UTC @endif</span>
                @endif
            </div>
        @empty
            <p>No commissions yet.</p>
        @endforelse
        {{ $entries->withQueryString()->links('pager') }}
    </section>
@endif
@endsection
