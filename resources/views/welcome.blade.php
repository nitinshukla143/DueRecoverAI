@extends('layouts.app')
@section('title', 'Payment follow-ups')
@section('content')
<div class="row align-items-center gy-5 hero">
    <section class="col-lg-6 pe-lg-5">
        <p class="eyebrow">ACCOUNTS RECEIVABLE</p>
        <h1 class="fw-bold">Keep track of <span>every promise.</span></h1>
        <p class="lead text-secondary my-4">See what a customer promised, what they paid and when to follow up across currencies and time zones.</p>
        <a class="btn btn-primary rounded-pill px-4 py-3" href="{{ auth()->check() ? route('dashboard') : route('register') }}">{{ auth()->check() ? 'Open dashboard' : 'Create your workspace' }} →</a>
    </section>
    <section id="example" class="col-lg-6" aria-label="Sample invoice">
        <div class="preview bg-body rounded-5 p-4 p-sm-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <strong>Invoice #1042</strong>
                <span class="badge rounded-pill text-bg-light p-2">Sample data</span>
            </div>
            <p class="text-secondary mb-1">Northstar Studio · London</p>
            <h2 class="display-6 fw-bold">GBP 3,000 <small class="fs-6 text-secondary">invoice total</small></h2>
            <blockquote class="rounded-4 p-3 my-4">“We’ll pay £1,000 on Friday and the rest on 30 June.”</blockquote>
            <div class="d-flex gap-2 mb-3" role="group" aria-label="Payment scenario">
                <button class="btn btn-outline-primary active" aria-pressed="true" data-scenario="promise">Promise received</button>
                <button class="btn btn-outline-primary" aria-pressed="false" data-scenario="paid">Payment verified</button>
            </div>
            <div aria-live="polite">
                <p id="promise" class="mb-0">The full GBP 3,000 remains due until the payment is verified.</p>
                <p id="paid" class="mb-0" hidden>GBP 1,000 received. Follow up on the remaining GBP 2,000 on 30 June, London time.</p>
            </div>
        </div>
    </section>
</div>
@endsection
