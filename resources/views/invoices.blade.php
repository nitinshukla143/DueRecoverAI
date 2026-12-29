@extends('layouts.workspace')
@section('title', 'Invoices')
@section('workspace')
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h1 class="me-auto">{{ __('Invoices') }}</h1>
    <details class="action-menu">
        <summary class="btn border">{{ __('More') }} ⌄</summary>
        <div class="panel">
            <a href="{{ route('inventory') }}">Catalog invoice</a>
            <a href="{{ route('invoice-automation') }}">Invoice automation</a>
            <a href="{{ route('imports') }}">{{ __('Import') }}</a>
        </div>
    </details>
    <a href="{{ route('invoices.create') }}" class="btn btn-primary">+ {{ __('New invoice') }}</a>
</div>
<section class="panel p-4">
    <form class="list-filters" method="get" action="{{ route('invoices') }}">
        <input type="search" name="q" class="form-control" aria-label="Search invoices" placeholder="Invoice number or customer" maxlength="100" value="{{ $term }}">
        <select name="status" class="form-select" aria-label="Payment status">
            @foreach([''=>'All statuses','open'=>'Open','overdue'=>'Overdue','partial'=>'Partially paid','paid'=>'Paid'] as $key=>$label)
                <option value="{{ $key }}" @selected($status===$key)>{{ __($label) }}</option>
            @endforeach
        </select>
        <select class="form-select" name="currency" aria-label="Currency">
            <option value="">All currencies</option>
            @foreach(App\Services\Regional::CURRENCIES as $code)<option @selected($currency===$code)>{{ $code }}</option>@endforeach
        </select>
        <button class="btn btn-primary">{{ __('Search') }}</button>
        @if($term!=='' || $status!=='' || $currency!=='')<a href="{{ route('invoices') }}">{{ __('Clear') }}</a>@endif
    </form>
    <h2 class="h5">{{ $status || $currency || $term!=='' ? __('Matching invoices') : __('All invoices') }} · {{ $invoices->total() }}</h2>
    @if($invoices->count())
        <div class="bill-head" aria-hidden="true">
            <span>{{ __('Customer') }} / {{ __('Invoice') }}</span><span>{{ __('Due') }}</span><span>{{ __('Status') }}</span><span>{{ __('Balance due') }}</span>
        </div>
    @endif
    @forelse($invoices as $invoice)
        @include('invoice-row')
    @empty
        <p>{{ $status || $currency || $term!=='' ? 'No matching invoices. Try another search.' : 'No invoices yet. Create one or import a spreadsheet.' }}</p>
    @endforelse
    {{ $invoices->withQueryString()->links('pager') }}
</section>
@endsection
