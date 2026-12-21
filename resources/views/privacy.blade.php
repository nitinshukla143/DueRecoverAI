@extends('layouts.app')
@section('title','Privacy and data controls')
@section('description','Understand which records DueRecover AI uses, how optional services receive information and where to find workspace privacy controls.')
@section('content')
<article class="reading-column policy">
    <p class="eyebrow">Privacy</p>
    <h1>How DueRecover AI uses data</h1>
    <p>Businesses use DueRecover AI to manage invoices and payment follow-up. If a business sent you an invoice, contact that business about its use of your information.</p>
    <h2>Account and workspace records</h2>
    <p>The application stores account details, business settings and records you add, including client contact details, invoices, payment references and replies. Connected financial services can add bank entries and balances. These records support payment tracking, reports and reminders.</p>
    <h2>Cookies and preferences</h2>
    <p>Session cookies support sign-in and form security. Choosing Remember me can keep you signed in between visits. The browser saves your light or dark theme locally.</p>
    <h2>Optional services</h2>
    <p>Enabled email, WhatsApp, voice, banking and payment providers process information needed for their functions. External AI features may send questions, message text or financial summaries to the configured provider. Review prompts before continuing. Owners can enable private AI in Region &amp; privacy.</p>
    <h2>History and access</h2>
    <p>Clearing chat removes its session history. It does not delete invoice, audit or report records. Workspace owners can export customer records and redact eligible communication history in Region &amp; privacy. Some transaction records remain linked to invoices for reconciliation.</p>
    <h2>Privacy questions</h2>
    <p>For an account or data enquiry, <a href="{{ route('contact') }}">find the right contact</a>. Avoid sending credentials or payment details.</p>
</article>
@endsection
