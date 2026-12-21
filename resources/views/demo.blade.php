@extends('layouts.app')
@section('title','Product tour')
@section('description','Watch a fictional studio reconcile a partial payment, review a Spanish reminder and check its cash profit in just over two minutes.')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Product tour</p>
    <h1>Follow a payment in <span>2 min 5 sec.</span></h1>
    <p>Watch a fictional studio record a receipt and decide who needs a reminder. No live payments or messages take place.</p>
</header>
<section class="row g-4 align-items-start">
    <div class="col-lg-8">
        <video class="w-100 rounded-4 shadow-sm bg-dark" width="1440" height="900" style="height:auto" playsinline controls preload="metadata" aria-label="DueRecover AI walkthrough with English narration and open captions" id="tour" poster="{{ asset('tour-poster.jpg') }}" src="{{ route('demo.video') }}">
            <a href="{{ route('demo.video') }}">Download the video</a>
        </video>
        <details class="mt-3"><summary>Read the transcript</summary><div class="p-3">
            <p>A client promises a thousand pounds. The full three thousand remains due.</p>
            <p>Once the studio verifies the payment, the balance falls to two thousand pounds.</p>
            <p>A studio can import invoices and keep each client’s reply with the right balance.</p>
            <p>Create an account, then choose a business currency and time zone.</p>
            <p>In our fictional studio, $3,425 is overdue. Which clients need a reminder?</p>
            <p>Collection priorities separate invoices ready for follow-up from those needing review.</p>
            <p>One client disputes a charge. The studio pauses reminders while it investigates.</p>
            <p>Juniper Books owes $750. The owner checks a new $250 receipt.</p>
            <p>Recording that receipt leaves $500 outstanding on this invoice.</p>
            <p>A local template drafts a Spanish reminder for review. Nothing goes to the client.</p>
            <p>The receipt brings overdue balances down to $3,175. The other client’s promise stays open.</p>
            <p>Now the studio imports eight weeks of fictional bank activity to review cash flow.</p>
            <p>The cash profit estimate uses sales receipts and operating expenses over thirty days.</p>
            <p>Spending rose against the previous period. The owner can review the largest expenses.</p>
            <p>The owner asks why. The assistant shows which sales and expenses make up cash profit.</p>
            <p>A daily review proposes a task. Both delivery channels are in simulation.</p>
            <p>Approval adds an internal task. The owner can mark it complete after checking the records.</p>
            <p>The help center walks new teammates through setup, imports and payment questions.</p>
            <p>The free plan covers ten invoices per month. Starter raises that limit to one hundred.</p>
        </div></details>
    </div>
    <div class="col-lg-4">
        <div class="panel p-4">
            <h2 class="h5 fw-bold">Jump to a chapter</h2>
            @foreach([0=>'Promise or payment?',12=>'Explore features and setup',23=>'Review overdue invoices',44=>'Record a partial payment',58=>'Draft a Spanish reminder',73=>'Check cash profit',99=>'Approve a task',112=>'Find help',118=>'Compare plans'] as $seconds=>$label)
                <a class="chapter" href="{{ route('demo.video') }}#t={{ $seconds }}" data-seek="{{ $seconds }}"><span>{{ gmdate('i:s',$seconds) }}</span>{{ $label }}</a>
            @endforeach
        </div>
        <a class="btn btn-primary w-100 mt-3 py-3" href="{{ route(auth()->check()?'dashboard':'register') }}">{{ auth()->check()?'Open dashboard':'Create free workspace' }} →</a>
    </div>
</section>
@endsection
