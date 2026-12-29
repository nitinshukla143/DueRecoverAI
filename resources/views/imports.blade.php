@extends('layouts.workspace')
@section('title', 'Import invoices')
@section('workspace')
<h1>Import invoices</h1>
@isset($summary)
<section class="panel p-4 mt-4">
    <h2 class="h5">Check before saving</h2>
    <p>{{ $summary['count'] }} invoices · {{ $summary['contacts'] }} new customers · {{ $workspace->currency }}. Preview expires in ten minutes.</p>
    <div class="table-responsive"><table class="table"><caption>First five rows at most</caption><thead><tr><th>Number</th><th>Customer</th><th>Due</th><th>Amount</th></tr></thead>
    <tbody>@foreach($summary['sample'] as $row)<tr><td>{{ $row['number'] }}</td><td>{{ $row['customer'] }}</td><td>{{ $row['due_on'] }}</td><td>{{ $row['amount'] }}</td></tr>@endforeach</tbody></table></div>
    <form method="post" action="{{ route('imports.store') }}">@csrf
        <input type="hidden" name="confirmation" value="{{ $token }}">
        <button class="btn btn-primary">Confirm import</button> <a href="{{ route('imports') }}">Start over</a>
    </form>
</section>
@else
<p class="mt-3">Remaining capacity · {{ $remaining['invoices'] }} invoices this month and {{ $remaining['customers'] }} new customers. <a href="{{ route('billing') }}">Review limits</a></p>
<section class="panel p-4 mt-4">
    <h2 class="h5">CSV or Excel workbook</h2>
    <p>Use a UTF-8 CSV or a single XLSX worksheet with these columns in any order.</p>
    <code class="text-break">{{ implode(', ',App\Services\InvoiceImport::HEADER) }}</code>
    <ul class="my-4">
        <li>Use YYYY-MM-DD dates and plain {{ $workspace->currency }} amounts without separators or currency symbols.</li>
        <li>Use unique invoice numbers with letters, digits, hyphens or underscores.</li>
        <li>Customer emails match existing contacts. Names must match too. New contacts are created automatically.</li>
        <li>Up to 500 invoices and 2 MB. Replace formulas with values.</li>
    </ul>
    <a href="{{ route('imports.template') }}">Download CSV template ↓</a>
    <form method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="mt-4 border-top pt-4">
        @csrf
        <label class="w-100">Invoice file<input type="file" class="form-control" name="file" required accept=".csv,.xlsx"></label>
        <p class="small mt-2">All rows must pass validation before any invoices are saved.</p>
        <button class="btn btn-primary" name="preview" value="1">Preview import</button>
    </form>
</section>
@endisset
@endsection
