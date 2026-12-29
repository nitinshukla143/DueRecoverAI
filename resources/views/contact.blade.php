@extends('layouts.app')
@section('title','Contact and support')
@section('description','Get help with your workspace, report an invoice issue or find the right contact for a privacy request.')
@section('content')
<header class="page-intro"><p class="eyebrow">Contact</p><h1>Get help from the <span>right team.</span></h1></header>
<section class="panel p-4 mb-4 d-flex flex-wrap gap-3 align-items-center">
    <div class="me-auto"><h2 class="h4">Considering a paid plan?</h2><p class="mb-0">Request a proposal and review pricing in your account.</p></div>
    <a class="btn btn-primary" href="{{ route('sales') }}">Request a proposal</a>
</section>
<div class="row g-4">
    <section class="col-lg-6">
        <div class="panel p-4 p-md-5 h-100">
            <h2 class="h4 fw-bold">Workspace and account support</h2>
        <p>Missing a dashboard or an invoice? Check the selected business and ask its owner to confirm your role. Collection agents see only assigned cases.</p>
            @if(config('app.support_email'))
                <p>Contact {{ config('app.operator') ?: config('app.name') }} about your account, billing or privacy. Include the page name and a short description of the issue.</p>
                <a href="mailto:{{ config('app.support_email') }}" class="text-break fw-bold">{{ config('app.support_email') }}</a>
            @else
                <p>Direct email support is unavailable. For a team invitation or access issue, ask your workspace owner. For sign-in and billing instructions, use the help center.</p>
            @endif
            <div class="mt-4"><a class="btn btn-primary" href="{{ route('help') }}">Visit the help center</a></div>
        </div>
    </section>
    <section class="col-lg-6">
        <div class="panel p-4 p-md-5 h-100">
            <h2 class="h4 fw-bold">Questions about an invoice</h2>
            <p><a href="{{ route('customer.index') }}">Sign in to My invoices</a> or <a href="{{ route('register',['customer'=>1]) }}">create a customer account</a>.</p>
            <p>Contact the business named on the invoice about an incorrect charge, a payment you already made or a refund. Use a contact method you recognize.</p>
            <p>Include your invoice number and payment date. Keep private payment links, passwords, card numbers and bank details out of email.</p>
            <a href="{{ route('privacy') }}">How we handle data →</a>
        </div>
    </section>
</div>
@endsection
