@extends('layouts.app')
@section('title','Features')
@section('description','Explore invoice imports, multilingual reminders, dispute handling, reconciliation, and owner-approved financial reviews for small businesses.')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Product features</p>
    <h1>From purchase order to <span>paid invoice.</span></h1>
    <p>Track what you bought, what you sold and what customers still owe. Review the numbers in a separate ledger for each currency.</p>
</header>
@php
    $sectors=['bookkeepers'=>['Bookkeepers','Review each business separately, match statement entries and share a weekly review with the owner.'],'agencies'=>['Agencies','Track retainers across clients, assign overdue invoices and review disputes before following up.'],'freelancers'=>['Freelancers','Add your first customer while creating an invoice. Record partial receipts and follow up on the remaining balance.']];
    $sector=request()->string('industry')->toString();
@endphp
<section class="panel p-4 mb-4">
    <nav class="d-flex flex-wrap gap-3" aria-label="Industry examples">@foreach($sectors as $key=>$item)<a href="{{ route('features',['industry'=>$key]) }}">{{ $item[0] }}</a>@endforeach</nav>
    @if(isset($sectors[$sector]))
    <h2 class="mt-3">{{ $sectors[$sector][0] }}</h2><p>{{ $sectors[$sector][1] }}</p>
    <a class="btn btn-primary" href="{{ auth()->check()?route('dashboard'):route('register',['ref'=>'industry_'.$sector]) }}">Get started</a>
    @endif
</section>
@foreach([
    ['Invoice management','See what each client owes','Create a PDF invoice or import a CSV or Excel file. Record partial payments with a date and reference, then check the balance in the invoice currency.','A client pays $250 against a $750 balance. The next reminder shows $500.'],
    ['Follow-up','Give each reply the right response','Draft multilingual reminders and review replies in the inbox. Track promises separately and pause reminders when a client disputes a charge.','A client questions a duplicate fee. Put the invoice on hold while a teammate reviews it.'],
    ['Reconciliation','Check a payment against the bank','Import statement entries and review proposed invoice matches. Resolve exceptions before treating uncertain transactions as receipts.','Two invoices have the same total. Check the reference and customer before matching either one.'],
    ['Inventory','See what is ready to sell','Receive whole purchase orders, track weighted costs and check reorder warnings. Itemized invoices deduct products when issued. Services leave stock unchanged.','Receive ten prints and sell three. Seven remain, even before the customer pays.'],
    ['Client records','Keep the agreement with the invoice','Share versioned documents, collect typed acceptance and let customers save verified invoice links. Schedule recurring invoices and monthly statements.','A client can revisit the accepted proposal and check the balance before paying.'],
    ['General ledger','Separate profit from money received','Review the trial balance, profit and loss, balance sheet and GST or VAT activity. Record supplier payments and credits against unpaid purchases.','A $150 sale with $60 of product costs earns $90 gross profit. A $50 receipt leaves $100 due.'],
    ['Team access','Give each teammate a focused dashboard','Owners invite managers, agents and specialists. Managers assign cases and review escalations. Agents see the cases assigned to them.','Give a reviewer access to stock levels and receipts without sharing all your customer records.'],
    ['Workspace navigation','Find a record without losing your place','Search the menu with Ctrl+K or Cmd+K. Filter invoices by currency and status. Browse suppliers, orders and products independently.','Choose one product, switch catalog pages and add another line to the same draft.'],
    ['Finance assistant','Understand the numbers behind a decision','Compare cash sales and expenses, track goals and review projected cash runway. Ask follow-up questions, then approve or dismiss a proposed internal task.','Spending rose this week. Ask what changed and assign yourself a review before making a decision.']
] as [$area,$heading,$detail,$example])
    <section class="feature-row row gy-3">
        <div class="col-lg-3"><p class="eyebrow">{{ $area }}</p></div>
        <div class="col-lg-5"><h2 class="h3 fw-bold">{{ $heading }}</h2><p class="text-body-secondary">{{ $detail }}</p></div>
        <div class="col-lg-4"><div class="example-note"><strong>Example</strong><p class="mb-0 mt-2">{{ $example }}</p></div></div>
    </section>
@endforeach
<p class="text-body-secondary small">Online payments, AI interpretation, bank connections and external messages require separate provider configuration. Availability varies by workspace.</p>
<section class="site-cta"><h2>See the workflow in action.</h2><a class="btn btn-light px-4 py-3" href="{{ route('demo') }}">Watch the tour →</a></section>
@endsection
