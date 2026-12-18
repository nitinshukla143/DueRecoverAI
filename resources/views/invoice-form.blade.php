@extends('layouts.workspace')
@section('title', 'Invoice details')
@section('workspace')
@php($currency = $invoice?->currency ?? $workspace->currency)
<h1>{{ $invoice ? 'Edit invoice' : 'New invoice' }}</h1>
@if($customers->isEmpty())
    <p class="panel p-4 mt-4"><a href="{{ route('customers') }}">Add a customer</a> before creating an invoice.</p>
@else
<form class="panel row g-3 mx-0 mt-4 p-3 pb-4" method="post" action="{{ $invoice ? route('invoices.update',$invoice->id) : route('invoices.store') }}">
    @csrf
    @if($invoice) @method('PUT') @endif
    <label class="col-md-7">Bill to
        <select class="form-select" name="customer_id" required>
            <option value="">Select a customer</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id',$invoice?->customer_id ?? request('customer')) == $customer->id)>{{ $customer->name }} · {{ $customer->email }}</option>
            @endforeach
        </select>
    </label>
    <label class="col-md-5">Invoice number<input class="form-control" required name="number" maxlength="50" placeholder="INV-001" pattern="[A-Za-z0-9_\-]+" value="{{ old('number',$invoice?->number) }}"></label>
    <label class="col-12">Description<input class="form-control" name="description" maxlength="255" required value="{{ old('description',$invoice?->description) }}"></label>
    <label class="col-md-4">Issue date<input type="date" class="form-control" name="issued_on" required max="{{ $today }}" value="{{ old('issued_on',$invoice?->issued_on ?? $today) }}"></label>
    <label class="col-md-4">Due date<input type="date" class="form-control" name="due_on" required value="{{ old('due_on',$invoice?->due_on) }}"></label>
    <label class="col-md-4">Total ({{ $currency }})<input class="form-control" name="amount" inputmode="decimal" required value="{{ old('amount',$invoice ? App\Services\Ledger::format($invoice->total,$currency,false) : '') }}"></label>
    <div class="d-flex align-items-center gap-3 mt-4"><button class="btn btn-primary">Save invoice</button><a href="{{ route('invoices') }}">Cancel</a></div>
</form>
@endif
@endsection
