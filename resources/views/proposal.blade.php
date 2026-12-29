@extends('layouts.app')
@section('title','Sales proposal')
@section('content')
<div class="mx-auto py-4" style="max-width:720px">
    <p class="eyebrow">DueRecover AI · Sales</p>
    @if(!$lead)
        <h1>Request a proposal</h1>
        <p>Choose a plan and tell us when you want to start. Return here to check the team's response.</p>
        <form method="post" action="{{ route('sales.store') }}" class="panel p-4 vstack gap-3">
            @csrf
            <label>Plan<select class="form-select" name="plan" required>
                @foreach(config('billing.plans') as $key=>$plan)
                    @continue($key==='free')
                    <option value="{{ $key }}">{{ ucfirst($key) }} · USD {{ $plan['usd'] }} / INR {{ $plan['inr'] }} monthly</option>
                @endforeach
            </select></label>
            <label>Buying timeline<select class="form-select" name="timeline"><option value="now">Ready now</option><option value="month">Within a month</option><option value="later">Exploring</option></select></label>
            @if(auth()->user()->hasVerifiedEmail())
                <label><input type="checkbox" class="form-check-input" name="consent" value="1"> Send me one email reminder about this request in two days.</label>
            @else
                <small>Email reminders require a verified account. You can still review your proposal here.</small>
            @endif
            <button class="btn btn-primary">Request proposal</button>
            <small>No charge or subscription change. <a href="{{ route('privacy') }}">How we use your data</a></small>
        </form>
    @else
        <h1>{{ ucfirst($lead->plan) }} proposal</h1>
        <article class="panel p-4 my-4">
            <p class="text-break">Request #{{ $lead->id }} · {{ auth()->user()->name }}</p>
            @if($lead->outcome==='proposal')
                <p class="fs-4 fw-bold">USD {{ $lead->price_usd }} or INR {{ $lead->price_inr }} per month</p>
                <p>Annual equivalent · USD {{ 12*$lead->price_usd }} or INR {{ 12*$lead->price_inr }} upfront</p>
                <p>Indicative quote issued {{ $lead->quoted_at }} UTC. Confirm current limits, provider availability and final pricing in Billing. This document is not an invoice.</p>
                <p class="d-print-none">Use your browser’s Print option to save a PDF.</p>
            @elseif(in_array($lead->outcome,['won','existing']))
                <p>Subscription payment recorded. Review your billing history for details.</p>
            @elseif($lead->outcome==='lost')
                <p>This request is closed. <a href="{{ route('contact') }}">Contact support</a> for further help.</p>
            @else
                <p>{{ $lead->stage==='qualified'?'Your request has been qualified.':'Your request is waiting for review.' }}</p>
            @endif
            <a href="{{ route('billing') }}" class="btn btn-primary d-print-none">Review billing</a>
        </article>
        @if($lead->consent_at)
            <form method="post" action="{{ route('sales.store') }}" class="d-print-none">@csrf
                <button class="btn btn-outline-secondary" name="action" value="stop">Turn off sales email</button>
            </form>
        @endif
    @endif
</div>
@endsection
