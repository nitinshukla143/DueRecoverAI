@extends('layouts.workspace')
@section('title', 'Invoices')
@section('workspace')
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h1 class="me-auto">{{ __('Invoices') }}</h1>
    <a class="btn border" href="{{ route('inventory') }}">Catalog invoice</a>
    <a class="btn border" href="{{ route('invoice-automation') }}">Invoice automation</a>
    <a href="{{ route('imports') }}">{{ __('Import') }}</a>
    <a href="{{ route('invoices.create') }}" class="btn btn-primary">+ {{ __('New invoice') }}</a>
</div>
<section class="panel p-4">
    <h2 class="h5">{{ __('All invoices') }} · {{ $invoices->total() }}</h2>
    @forelse($invoices as $invoice)
        @include('invoice-row')
    @empty
        <p>No invoices yet. Create one or import a spreadsheet.</p>
    @endforelse
    {{ $invoices->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
