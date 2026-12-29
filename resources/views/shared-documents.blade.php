@extends('layouts.app')
@section('title','Shared documents')
@section('content')
<div class="mx-auto py-3" style="max-width:800px">
    <a href="{{ route('customer.index') }}">← My invoices</a>
    @isset($agreement)
        <article class="panel p-4 my-3 text-break">
            <p class="eyebrow">Agreement · Version {{ $document->revision }}</p>
            <h1>{{ $agreement->title }}</h1>
            <p>{{ $agreement->business }} · {{ $agreement->customer }}</p>
            @if($agreement->invoice)<p>Invoice {{ $agreement->invoice }}</p>@endif
            @if($agreement->renewal)<p>Renewal {{ $agreement->renewal }}</p>@endif
            <div class="border-top border-bottom py-3 mb-3" style="white-space:pre-wrap">{{ $agreement->terms }}</div>
            <a href="{{ route('shared-documents.download',$document->id) }}">Download PDF ↓</a>
            @if($document->signed_at)
                <p class="alert alert-success mt-3">Signed {{ $document->signed_at }} UTC</p>
            @else
                <form class="vstack gap-3 mt-4" method="post" action="{{ route('shared-documents.sign',$document->id) }}">
                    @csrf
                    <input type="hidden" name="digest" value="{{ $document->digest }}">
                    <label>Type your full name to sign<input required class="form-control" name="signer" maxlength="120" autocomplete="name"></label>
                    <label>Confirm your account password<input type="password" class="form-control" required name="current_password" autocomplete="current-password"></label>
                    <label><input type="checkbox" class="form-check-input" name="agree" value="1" required> I have reviewed this version and agree to sign electronically.</label>
                    <small>Your typed name, verified email, account ID, acceptance time and version fingerprint will be recorded. The business can download the signed PDF.</small>
                    <button class="btn btn-primary">Sign version {{ $document->revision }}</button>
                </form>
            @endif
        </article>
        <a href="{{ route('shared-documents') }}">All shared documents</a>
    @else
        <h1 class="my-4">Shared documents</h1>
        @forelse($documents as $item)
            <article class="panel p-4 mb-3 d-flex align-items-center gap-2 flex-wrap text-break">
                <div class="me-auto">
                    <h2 class="h5">{{ $item->title }} · v{{ $item->revision }}</h2>
                    {{ $item->business }}<br><small>Access ends {{ $item->expires_at }} UTC</small>
                </div>
                @if($item->kind==='agreement')
                    <a class="btn btn-primary" href="{{ route('shared-documents.review',$item->id) }}">{{ $item->signed_at?'View signed agreement':'Review and sign' }}</a>
                @endif
                <a class="btn border" href="{{ route('shared-documents.download',$item->id) }}">Download ↓</a>
            </article>
        @empty
            <p>No active shares. For an invoice attachment, save the private invoice link first.</p>
        @endforelse
        {{ $documents->withQueryString()->links('pager') }}
    @endisset
</div>
@endsection
