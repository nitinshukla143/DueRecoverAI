@extends('layouts.workspace')
@section('title','Invoice automation')
@section('workspace')
@php($money=fn($value,$currency)=>$currency.' '.App\Services\Regional::money($value,$currency))
<header class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <div class="me-auto"><p class="eyebrow">Receivables · {{ $workspace->timezone }}</p><h1>Invoice automation</h1></div>
    <a href="{{ route('invoices') }}">All invoices</a>
    <form method="post" action="{{ route('invoice-automation.store') }}" data-confirm="Issue due monthly invoices and eligible fees and generate this month’s statements?">
        @csrf<button name="action" value="run" class="btn btn-primary">Run due items</button>
    </form>
</header>
@include('invoice-summary')
@if($customers->isEmpty())
    <section class="panel p-4"><a href="{{ route('customers') }}">Add a customer</a> to set up billing.</section>
@else
<section class="panel p-4 mb-4">
    <h2 class="h4">Invoice templates</h2>
    <p>Manual templates issue once per date. Monthly runs use the original day or the last day of shorter months. No automatic charge or email.</p>
    @foreach($templates as $template)
        <form class="d-flex flex-wrap align-items-center gap-3 border-top py-3" method="post" action="{{ route('invoice-automation.store') }}" data-confirm="{{ $template->next_on?'Stop future monthly invoices?':'Issue this invoice for today?' }}">
            @csrf<input type="hidden" name="template" value="{{ $template->id }}">
            <div class="me-auto text-break">
                <strong>{{ $template->name }}</strong> · {{ $template->customer }}
                <div>{{ $template->description }}</div>
                <small>{{ $money($template->amount,$template->currency) }} · Net {{ $template->terms }} days · {{ $template->next_on?'Next '.$template->next_on:'Manual' }}</small>
                @if($template->fee)<div class="small">Fee {{ $money($template->fee,$template->currency) }} · {{ $template->grace }} grace days</div>@endif
                @if($template->discount)<div class="small">Credit {{ $money($template->discount,$template->currency) }} within {{ $template->early_days }} days</div>@endif
                @if($template->issue)<div class="text-danger">{{ $template->issue }}</div>@endif
            </div>
            <button class="btn border" name="action" value="{{ $template->next_on?'pause':'issue' }}">{{ $template->next_on?'Stop monthly':'Issue today' }}</button>
        </form>
    @endforeach
    {{ $templates->withQueryString()->links('pager') }}
    <details class="border-top pt-3" @if($templates->isEmpty()) open @endif>
        <summary class="fw-bold">Create template</summary>
        <form class="row g-3 mt-1" method="post" action="{{ route('invoice-automation.store') }}">
            @csrf
            <label class="col-md-6">Template name<input name="name" required maxlength="80" class="form-control"></label>
            <label class="col-md-6">Customer<select name="customer_id" class="form-select" required>
                @foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach
            </select></label>
            <label class="col-12">Invoice description<input required maxlength="255" name="description" class="form-control"></label>
            <label class="col-sm-4">Currency<select name="currency" class="form-select">
                @foreach(App\Services\Regional::CURRENCIES as $currency)<option @selected($workspace->currency===$currency)>{{ $currency }}</option>@endforeach
            </select></label>
            <label class="col-sm-4">Amount · no added tax<input required name="amount" inputmode="decimal" class="form-control"></label>
            <label class="col-sm-4">Due in days<input required name="terms" type="number" min="1" max="365" value="14" class="form-control"></label>
            <label class="col-md-6">Early discount amount<input name="discount" inputmode="decimal" class="form-control" placeholder="Optional"></label>
            <label class="col-md-6">Discount days from issue<input required name="early_days" type="number" min="0" value="0" class="form-control"></label>
            <label class="col-md-6">One-time late fee<input name="fee" inputmode="decimal" class="form-control" placeholder="Optional"></label>
            <label class="col-md-6">Grace days after due date<input required name="grace" type="number" min="0" max="365" value="7" class="form-control"></label>
            <p class="small mb-0">Exact discounted settlement earns a credit. Unpaid balances can trigger a separate fee invoice after grace. Generated invoices are locked.</p>
            <label class="col-md-6">Monthly start date<input name="start_on" type="date" required min="{{ $today }}" value="{{ $today }}" class="form-control"></label>
            <label class="col-md-6 align-self-end"><input type="checkbox" class="form-check-input" name="monthly" value="1"> Issue automatically each month</label>
            <label><input type="checkbox" class="form-check-input" name="agreed" value="1"> I confirm the customer agreed to recurring billing and any fees or discounts selected.</label>
            <div><button class="btn btn-primary" name="action" value="create">Save template</button></div>
        </form>
    </details>
</section>
@if($fees->total())
<section class="panel p-4 mb-4">
    <h2 class="h5">Pending late fees</h2>
    <p class="small">Open disputes, payment plans and active checkouts defer fees. Stopping monthly billing preserves existing terms.</p>
    @foreach($fees as $fee)
        <form method="post" class="d-flex gap-2 flex-wrap align-items-center border-top py-2" action="{{ route('invoice-automation.store') }}" data-confirm="Permanently waive this pending fee?">
            @csrf<input type="hidden" name="invoice" value="{{ $fee->id }}">
            <a href="{{ route('invoices.show',$fee->id) }}">{{ $fee->number }}</a>
            <span class="me-auto">{{ $money($fee->late_fee,$fee->currency) }} from {{ $fee->fee_on }}</span>
            <button class="btn border" name="action" value="waive">Waive fee</button>
        </form>
    @endforeach
    {{ $fees->withQueryString()->links('pager') }}
</section>
@endif
<section class="panel p-4 mb-4">
    <h2 class="h4">Customer limits and statements</h2>
    <p class="small">Saving replaces both settings for one currency. Leave the limit blank for unlimited credit. Statements capture balances on the first eligible run each month.</p>
    @foreach($policies as $policy)
        <div class="border-top py-2">{{ $policy->name }} · {{ $policy->credit_limit?$money($policy->credit_limit,$policy->currency):$policy->currency.' unlimited' }} · Statements {{ $policy->statements?'on':'off' }}</div>
    @endforeach
    {{ $policies->withQueryString()->links('pager') }}
    <form method="post" action="{{ route('invoice-automation.store') }}" class="row g-3 mt-1">
        @csrf
        <label class="col-md-5">Customer<select name="customer_id" class="form-select">
            @foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach
        </select></label>
        <label class="col-md-3">Currency<select name="currency" class="form-select">
            @foreach(App\Services\Regional::CURRENCIES as $currency)<option @selected($workspace->currency===$currency)>{{ $currency }}</option>@endforeach
        </select></label>
        <label class="col-md-4">Credit limit<input name="credit_limit" inputmode="decimal" class="form-control"></label>
        <label><input class="form-check-input" type="checkbox" name="statements" value="1"> Generate monthly PDF statements for review</label>
        <div><button class="btn btn-outline-primary" name="action" value="policy">Save settings</button></div>
    </form>
</section>
<section class="panel p-4">
    <h2 class="h5">Statement archive</h2>
    @forelse($statements as $statement)
        <a class="d-block py-2 border-top" href="{{ route('invoice-automation.statement',$statement->id) }}">{{ $statement->name }} · {{ $statement->currency }} · {{ substr($statement->period,0,7) }} PDF ↓</a>
    @empty No snapshots yet. @endforelse
    {{ $statements->withQueryString()->links('pager') }}
</section>
@endif
@endsection
