@extends('layouts.app')
@section('title','Terms of use')
@section('description','Review account responsibilities, subscription limits and the use of payment reminders and financial estimates.')
@section('content')
<article class="reading-column policy">
    <p class="eyebrow">Terms of use</p>
    <h1>Using DueRecover AI</h1>
    <p>These service rules cover use of {{ config('app.name') }}@if(config('app.operator')) operated by {{ config('app.operator') }}@endif. Your business remains responsible for its invoices and client relationships.</p>
    <h2>Account access</h2>
    <p>Invite each teammate using their own account. Review access when responsibilities change and remove members who leave. Check the active business before entering a receipt, sending a reminder or sharing a document.</p>
    <p>Use an account you are authorized to manage. Keep sign-in details and payment links private. Review team access when a person changes roles or leaves your organization.</p>
    <h2>Responsible communication</h2>
    <p>Use accurate records and contact only people you have permission to reach. Respect opt-outs and disputes. Review drafts, recipients and schedules before enabling delivery. Do not use the service to harass or mislead anyone.</p>
    <h2>Payments and financial estimates</h2>
    <p>Record confirmed receipts separately from promises. Verify payment details with the relevant provider. Review AI suggestions and forecasts against your own records before acting. Estimated cash flow and collection scores cannot guarantee payment.</p>
    <p>Supplier payment entries record past activity. They do not transfer funds. Review ledger and tax summaries with your accountant before closing a year or filing a return.</p>
    <h2>Plans and renewals</h2>
    <p>Check <a href="{{ route('plans') }}">plan limits and prices</a> and confirm the recurring amount and currency at checkout. Manage eligible renewals in Billing. Contact the issuing business for questions about an invoice it sent you.</p>
    <h2>Questions</h2>
    <p>See <a href="{{ route('privacy') }}">privacy and data controls</a> or <a href="{{ route('contact') }}">contact support</a>.</p>
</article>
@endsection
