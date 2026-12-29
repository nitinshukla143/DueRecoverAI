@extends('layouts.app')
@section('title','Invoice tracking and payment reminders')
@section('description','Track client promises, pause reminders for disputed invoices and follow up on unpaid balances. Try the interactive invoice example without an account.')
@section('content')
<div class="row align-items-center row-gap-5 hero">
    <section class="col-lg-6 pe-xl-5">
        <p class="eyebrow d-flex align-items-center gap-2"><span class="status-dot"></span> For small businesses and agencies</p>
        <h1>Know when to <span>follow up.</span></h1>
        <p class="lead text-body-secondary my-4">See overdue invoices by currency, check the latest reply and assign the next follow-up. Record verified payments as they arrive.</p>
        <div class="d-flex gap-3 flex-wrap">
            <a class="btn btn-primary px-4 py-3" href="{{ auth()->check() ? route('dashboard') : route('register') }}">{{ auth()->check() ? 'Open dashboard' : 'Create free workspace' }} →</a>
            <a class="btn border bg-body px-4 py-3" href="{{ route('demo') }}"><span aria-hidden="true">▷</span> Watch the tour</a>
        </div>
        <p class="mt-3 small text-body-secondary">{{ config('billing.plans.free.invoices') }} invoices a month on Free. <a href="{{ route('plans') }}">Compare plans</a></p>
    </section>
    <section id="example" tabindex="-1" class="col-lg-6" aria-label="Sample invoice">
        <div class="demo-stage">
            <div class="invoice-preview bg-body">
                <div class="d-flex justify-content-between align-items-center gap-2 border-bottom pb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="client-avatar" aria-hidden="true">NS</span>
                        <div><strong>Northstar Studio</strong><div class="small text-body-secondary">Invoice #1042</div></div>
                    </div>
                    <span class="sample-label">Sample data</span>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mt-4">
                    <span class="text-body-secondary">Invoice total</span>
                    <strong>GBP 3,000</strong>
                </div>
                <blockquote class="rounded-4 px-3 py-3 my-3">“We’ll pay £1,000 on Friday and the rest on 30 June.”</blockquote>
                <p class="small fw-semibold mb-2">Try a payment update</p>
                <div class="d-flex gap-2 mb-3 sample-options" role="group" aria-label="Payment scenario">
                    <button class="btn btn-outline-primary active" aria-pressed="true" data-scenario="promise">Promise received</button>
                    <button class="btn btn-outline-primary" aria-pressed="false" data-scenario="paid">Payment verified</button>
                </div>
                <div class="scenario-result" aria-live="polite" aria-atomic="true">
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap"><strong>Balance due</strong><strong class="fs-4 amount" id="sample-balance">GBP 3,000</strong></div>
                    <progress id="sample-progress" class="w-100 mb-3" aria-label="Verified payment in pounds" value="0" max="3000"></progress>
                    <p id="promise" class="small text-body-secondary mb-0">The full GBP 3,000 remains due until the payment is verified.</p>
                    <p id="paid" class="small text-body-secondary mb-0" hidden>GBP 1,000 received. Follow up on the remaining GBP 2,000 on 30 June, London time.</p>
                </div>
            </div>
        </div>
    </section>
</div>
<section class="site-band" aria-labelledby="replies">
    <div class="row align-items-end mb-4 gy-2">
        <div class="col-lg-8"><p class="eyebrow">The collection workflow</p><h2 id="replies">Every reply changes the next step.</h2></div>
        <div class="col-lg-4 text-lg-end"><a href="{{ route('features') }}">Explore all features →</a></div>
    </div>
    <div class="row g-4">
        @foreach([['A client promises to pay','Track the promised date separately. The invoice stays open until you record a receipt.'],['A client disputes a charge','Pause reminders while your team checks the invoice. Keep the reply with the original record.'],['A client pays part of the bill','Record the amount received and prepare the next reminder for the remaining balance.']] as [$heading,$detail])
            <div class="col-md-4"><article class="border-top pt-4"><span class="step-index">0{{ $loop->iteration }}</span><h3 class="h5 fw-bold mt-3">{{ $heading }}</h3><p class="text-body-secondary">{{ $detail }}</p></article></div>
        @endforeach
    </div>
</section>
<section class="site-band">
    <div class="row align-items-center g-4">
        <div class="col-lg-4">
            <p class="eyebrow">Inside your workspace</p>
            <h2>Which invoices need attention?</h2>
            <p>Open a currency total in Overview to see the invoices behind it. Filter by payment status or search for a customer, then open the invoice to review receipts and promises.</p>
            <a href="{{ route('demo') }}">Watch the 84-second tour →</a>
        </div>
        <div class="col-lg-8">
            <picture>
                <source media="(max-width: 575px)" srcset="{{ asset('overview-phone.png') }}">
                <img class="img-fluid rounded-4 border shadow-sm" loading="lazy" src="{{ asset('overview-desktop.png') }}" alt="Sample workspace showing balances by currency and overdue invoices in Overview">
            </picture>
        </div>
    </div>
</section>
<section class="site-band">
    <p class="eyebrow">Inventory and accounting</p>
    <h2>What did that sale earn?</h2>
    <p class="lead">Buy ten prints at $20 each. Sell three at $50 each. Your catalog shows seven left and $90 in gross profit, even if the customer has only paid part of the invoice.</p>
    <a href="{{ route('demo') }}">Watch the sale and partial payment →</a>
</section>
<section class="site-cta">
    <div><h2>Start with your first invoice.</h2><p class="mb-0">Create it by hand or bring in your spreadsheet.</p></div>
    <a href="{{ route(auth()->check()?'invoices.create':'register') }}" class="btn btn-light px-4 py-3">{{ auth()->check()?'New invoice':'Start free' }} →</a>
</section>
@endsection
