@extends('layouts.workspace')
@section('title', 'Invoice details')
@section('workspace')
@php($currency = $invoice?->currency ?? $workspace->currency)
<h1>{{ __($invoice ? 'Edit invoice' : 'New invoice') }}</h1>
@if($quickNumber)
    <p class="alert alert-info mt-3">Quick invoice · Review the suggested number and due date before saving. Nothing is sent automatically.</p>
@endif
@if($suggestion)
<section class="alert alert-info mt-3">
    <strong>{{ $suggestion['label'] }} · {{ $suggestion['days'] }} days</strong>
    <p class="mb-1">{{ $suggestion['tip'] }}</p>
    @if($useTemplate)
        Check your agreed due date before saving. Changing the issue date leaves the due date unchanged.
    @else
        <a href="{{ route('invoices.create',['template'=>1,'customer'=>request('customer')]) }}">Start over with “{{ $suggestion['description'] }}” and suggested terms</a>
    @endif
</section>
@endif
<form class="panel row g-3 mx-0 mt-4 p-3 pb-4" method="post" action="{{ $invoice ? route('invoices.update',$invoice->id) : route('invoices.store') }}">
    @csrf
    @if($invoice) @method('PUT') @endif
    @if($customers->hasPages() || $customers->currentPage()>1)
        <div data-picker="customers_page">Customers {{ $customers->withQueryString()->links('pager') }}</div>
    @endif
    <label class="col-md-7">{{ __('Bill to') }}
        <select data-options="customers_page" class="form-select" name="customer_id" @required($invoice)>
            <option value="">{{ $invoice ? __('Select a customer') : 'New customer · enter details below' }}</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id',$invoice?->customer_id ?? request('customer')) == $customer->id)>{{ $customer->name }} · {{ $customer->email }}</option>
            @endforeach
        </select>
    </label>
    <label class="col-md-5">{{ __('Invoice number') }}<input class="form-control" required name="number" maxlength="50" placeholder="INV-001" pattern="[A-Za-z0-9_\-]+" value="{{ old('number',$invoice?->number ?? $quickNumber) }}"></label>
    @unless($invoice)
        <fieldset class="col-12" id="new-contact">
            <legend class="h6">New customer</legend>
            <div class="row g-3">
                <label class="col-sm-6">Customer name<input class="form-control" name="new_name" maxlength="255" value="{{ old('new_name') }}"></label>
                <label class="col-sm-6">Billing email<input type="email" class="form-control" name="new_email" maxlength="255" value="{{ old('new_email') }}"></label>
            </div>
            <small>Leave blank when using an existing customer. Saving never sends a message.</small>
        </fieldset>
    @endunless
    <label class="col-12">{{ __('Description') }}<input class="form-control" name="description" maxlength="255" required value="{{ old('description',$useTemplate?$suggestion['description']:$invoice?->description) }}"></label>
    <label class="col-md-4">{{ __('Issue date') }}<input type="date" class="form-control" name="issued_on" required max="{{ $today }}" value="{{ old('issued_on',$invoice?->issued_on ?? $today) }}"></label>
    <label class="col-md-4">{{ __('Due date') }}<input type="date" class="form-control" name="due_on" required value="{{ old('due_on',$invoice?->due_on ?? $suggestedDue) }}"></label>
    <label class="col-md-4">{{ __('Amount') }}<input class="form-control" name="amount" inputmode="decimal" required value="{{ old('amount',$invoice ? App\Services\Ledger::format($invoice->total-($invoice->tax_mode==='exclusive'?$invoice->tax_amount:0),$currency,false) : '') }}"></label>
    <label class="col-md-4">{{ __('Currency') }}
        <select class="form-select" name="currency" @disabled($invoice)>
            @foreach(App\Services\Regional::CURRENCIES as $code)<option @selected(($invoice?$currency:old('currency',$currency))===$code)>{{ $code }}</option>@endforeach
        </select>
    </label>
    <label class="col-md-4">{{ __('Tax') }}
        <select class="form-select" name="tax_type">
            @foreach(['none'=>'No tax','GST'=>'GST','VAT'=>'VAT'] as $key=>$text)<option value="{{ $key }}" @selected(old('tax_type',$invoice?->tax_type)===$key)>{{ __($text) }}</option>@endforeach
        </select>
    </label>
    <label class="col-md-4">{{ __('Rate') }} (%)<input class="form-control" name="tax_rate" type="number" min="0" max="100" step="0.01" value="{{ old('tax_rate',($invoice?->tax_basis??0)/100) }}"></label>
    <label class="col-md-6">{{ __('Price basis') }}
        <select class="form-select" name="tax_mode">
            <option value="exclusive">{{ __('Add tax to amount') }}</option>
            <option value="inclusive" @selected(old('tax_mode',$invoice?->tax_mode)==='inclusive')>{{ __('Amount includes tax') }}</option>
        </select>
    </label>
    <label class="col-md-6">{{ __('Tax registration') }}<input class="form-control" name="tax_id" maxlength="50" value="{{ old('tax_id',$invoice?->tax_id) }}"></label>
    <small>{{ __('Use a decimal point and no grouping separators.') }}</small>
    <div class="d-flex align-items-center gap-3 mt-4"><button class="btn btn-primary">{{ __('Save invoice') }}</button><a href="{{ route('invoices') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
