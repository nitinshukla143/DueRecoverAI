@extends('layouts.app')
@section('title','Help center')
@section('description','Find help with account access, invoice payments, reminders, imports and billing in DueRecover AI.')
@section('content')
<header class="page-intro"><p class="eyebrow">Help center</p><h1>What do you need <span>help with?</span></h1><p>Choose a question below or <a href="{{ route('demo') }}">watch the product tour</a>.</p></header>
<section class="reading-column">
    @foreach([
        'Getting started'=>[
            'How do I set up my workspace?'=>'Create an account, add your business name and choose your base currency, language and time zone. Open Customers to add your first client, then create an invoice.',
            'Can I bring in existing invoices?'=>'Choose Import invoices in your workspace. Download the template, match its columns and upload a CSV or Excel file. Check the import results before following up.',
            'How do I join an existing team?'=>'Sign in with your own account. Choose Join or open a team during setup or open Team and use the invitation from the workspace owner.'],
        'Payments and reminders'=>[
            'I received a payment link. Who can correct an invoice?'=>'Use the contact details on the original invoice to reach the business that issued it. Keep the private payment link out of support messages.',
            'How do I record a partial payment?'=>'Open the invoice and choose Record a verified payment. Enter only the amount received, the payment date and a reference. Check the details before saving. A promise belongs in Recovery.',
            'Why has a reminder stopped?'=>'Review the invoice for a dispute, an opt-out or a cleared balance. Check Communications for delivery status and confirm that the channel is configured before retrying.'],
        'Accounts and billing'=>[
            'What happens when I reach a plan limit?'=>'Open Billing to review usage and renewal dates. Monthly invoice and AI allowances reset at the start of the month in your workspace time zone. Customer limits apply to the current number of customer records.',
            'How do I stop a subscription renewal?'=>'In Billing, open Manage renewal for an eligible subscription. Confirm cancellation and check the resulting status. Your subscription and your clients’ invoice payments are separate.',
            'Can I keep AI questions local?'=>'A workspace owner can enable private AI in Region & privacy. Use local questions in Command Center. External AI interpretation requires configuration and permission.']
    ] as $group=>$questions)
        <h2 class="h4 fw-bold mt-5">{{ $group }}</h2>
        @foreach($questions as $question=>$answer)
            <details class="faq-item"><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
        @endforeach
    @endforeach
    <div class="d-flex gap-3 flex-wrap mt-4"><a class="btn btn-primary" href="{{ route('contact') }}">Contact support</a>@guest<a class="btn border" href="{{ route('password.request') }}">Reset password</a>@endguest</div>
</section>
@endsection
