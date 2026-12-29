@extends('layouts.app')
@section('title','Product tour')
@section('description','Watch a studio receive stock, invoice a client, verify a partial payment and review gross profit in 84 seconds.')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Product tour</p>
    <h1>From stock to sale in <span>84 seconds.</span></h1>
    <p>Start in Overview and follow a fictional print sale through Inventory, Invoices and the general ledger. See why a $150 sale leaves $100 due after a $50 receipt, while gross profit is $90.</p>
</header>
<section class="row g-4 align-items-start">
    <div class="col-lg-8">
        <video class="w-100 rounded-4 shadow-sm bg-dark" width="1440" height="900" style="height:auto" playsinline controls preload="metadata" aria-label="DueRecover AI walkthrough with English narration and open captions" id="tour" poster="{{ asset('tour-poster.jpg') }}" src="{{ route('demo.video') }}">
            <a href="{{ route('demo.video') }}">Download the video</a>
        </video>
        <details class="mt-3"><summary>Read the transcript</summary><div class="p-3">
            <p>A promise leaves the full balance due. Only record money you have verified.</p>
            <p>Harbor Design Studio checks overdue invoices before deciding who needs a reminder.</p>
            <p>The studio orders ten art prints at twenty dollars each. Stock stays at zero until delivery.</p>
            <p>The prints arrive. Receiving the order puts two hundred dollars of inventory on the books.</p>
            <p>A client buys three prints at fifty dollars each. Issuing the invoice takes them out of stock.</p>
            <p>The invoice shows three prints and a total of one hundred fifty dollars.</p>
            <p>The bank confirms a fifty dollar payment. The studio adds the date and a receipt reference.</p>
            <p>One hundred dollars is still due. The next reminder should cover only that amount.</p>
            <p>Seven prints remain. The sale earned ninety dollars in gross profit, even with a balance due.</p>
            <p>The studio owes its supplier two hundred dollars. Recording a payment here never sends money.</p>
            <p>The ledger combines these entries with earlier sales and receipts in the same currency.</p>
            <p>Enter your monthly volume to compare plans. This studio fits the Starter limits.</p>
        </div></details>
    </div>
    <div class="col-lg-4">
        <div class="panel p-4">
            <h2 class="h5 fw-bold">Jump to a chapter</h2>
            @foreach([0=>'Payment promises',7=>'Collections',14=>'Purchasing',21=>'Receiving stock',28=>'Catalog sales',35=>'Itemized invoices',42=>'Partial payments',49=>'Outstanding balance',56=>'Gross margin',63=>'Supplier balances',70=>'General ledger',77=>'Choosing a plan'] as $seconds=>$label)
                <a class="chapter" href="{{ route('demo.video') }}#t={{ $seconds }}" data-seek="{{ $seconds }}"><span>{{ gmdate('i:s',$seconds) }}</span>{{ $label }}</a>
            @endforeach
        </div>
        <a class="btn btn-primary w-100 mt-3 py-3" href="{{ route(auth()->check()?'dashboard':'register') }}">{{ auth()->check()?'Open dashboard':'Create free workspace' }} →</a>
    </div>
</section>
@endsection
