@extends('layouts.workspace')
@section('title','Documents')
@section('workspace')
<header class="d-flex align-items-center flex-wrap gap-3 mb-4">
    <div class="me-auto"><p class="eyebrow">Customer records</p><h1>{{ $invoice?'Attachments · '.$invoice->number:($history?'Version history':'Documents') }}</h1></div>
    <a href="{{ route('documents') }}" class="btn border">All documents</a>
    <a href="{{ route('documents',['renewals'=>1]) }}" class="btn btn-outline-primary">Renewals · {{ $reminders }}</a>
</header>
@if($invoice)
    <p>{{ $customers[$invoice->customer_id]->name }} · <a href="{{ route('invoices.show',$invoice->id) }}">Return to invoice</a></p>
@endif
@if($customers->isEmpty())
    <a href="{{ route('customers') }}">Add a customer to get started</a>
@elseif(!$history && !request()->boolean('renewals'))
    <div class="row g-3 mb-4">
        @foreach(['agreement'=>'Create agreement','file'=>'Upload document'] as $kind=>$label)
            <div class="col-lg-6">
                <details class="panel p-4">
                    <summary class="fw-bold">{{ $label }}</summary>
                    @include('document-form',['previous'=>null,'kind'=>$kind])
                </details>
            </div>
        @endforeach
    </div>
    <p class="small text-body-secondary">New versions are private. Share with a verified customer under My invoices → Shared documents. Invoice attachments also require a saved active invoice link. No email is sent.</p>
@endif
@forelse($documents as $document)
    <article class="panel p-4 mb-3 text-break">
        <div class="d-flex flex-wrap gap-3 align-items-start">
            <div class="me-auto">
                <span class="badge text-bg-light">{{ ucfirst($document->kind) }} · v{{ $document->revision }}</span>
                @if($document->signed_at)<span class="badge text-bg-success">Signed {{ $document->signed_at }} UTC</span>@endif
                @if($document->superseded_at)<span class="badge text-bg-secondary">Superseded</span>
                @elseif($document->expires_at>now()->toDateTimeString())<span class="badge text-bg-primary">Shared until {{ $document->expires_at }} UTC</span>
                @else<span class="badge text-bg-secondary">Private</span>@endif
                <h2 class="h5 my-2">{{ $document->title }}</h2>
                <div>{{ $customers[$document->customer_id]->name }} · {{ $customers[$document->customer_id]->email }}</div>
                <small>Saved {{ $document->created_at }} UTC</small>
                @if($document->invoice_id)<a class="ms-2" href="{{ route('invoices.show',$document->invoice_id) }}">Invoice #{{ $document->invoice_id }}</a>@endif
                @if($document->renew_on)<div class="mt-2 fw-semibold">{{ $document->renew_on<$today?'Renewal overdue':'Renewal' }} · {{ $document->renew_on }}</div>@endif
            </div>
            <a href="{{ route('documents.download',$document->id) }}" class="btn border">Download ↓</a>
            <a href="{{ route('documents',['series'=>$document->series]) }}" class="btn border">History</a>
        </div>
        @unless($document->superseded_at)
            <form method="post" action="{{ route('documents.access',$document->id) }}" class="d-flex flex-wrap gap-2 mt-3 align-items-center">
                @csrf
                @if($document->expires_at>now()->toDateTimeString())
                    <button class="btn btn-outline-danger" name="action" value="revoke">Revoke access</button>
                @else
                    <label>Days <input class="form-control d-inline-block w-auto" type="number" name="days" min="1" max="30" value="7" required></label>
                    <button class="btn btn-outline-primary" name="action" value="share">Share with customer</button>
                @endif
            </form>
            <details class="mt-3"><summary>Save a new version</summary>
                @include('document-form',['previous'=>$document,'kind'=>$document->kind])
            </details>
        @endunless
    </article>
@empty
    <section class="panel p-4">{{ request()->boolean('renewals')?'No renewals due within 30 days.':'No documents yet.' }}</section>
@endforelse
{{ $documents->withQueryString()->links('pager') }}
@endsection
