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
    <p>Inventory and accounting records can include supplier names and email addresses, product costs, purchase orders, returns, journal references and annual snapshots.</p>
    <p>Platform administrators can review account status, sign-in events, IP addresses, browser details and flagged activity. Workspace owners choose which specialists can see customer details, invoice balances, receipts, stock, purchase orders and support summaries.</p>
    <h2>Cookies and preferences</h2>
    <p>Workspace owners and platform support can read stored support conversations and ratings. Keep passwords, private links and customer records out of tickets. If you choose AI article matching, the app sends your question and article titles to OpenAI. It does not include your ticket history. Use general keywords for help searches because search terms appear in the page address.</p>
    <p>Session cookies support sign-in and form security. Choosing Remember me can keep you signed in between visits. The browser saves your light or dark theme locally.</p>
    <p>When you request a proposal, platform administrators see your account name, email, requested plan and buying timeline. We use subscription payment history to track conversion and aggregate outcomes to score leads locally. Optional sales email can be disabled on your proposal page.</p>
    <p>My invoices stores a link fingerprint and invoice association when you save a private link. The dashboard and statements include only active saved links matching your verified billing address. Removing a saved link leaves the business records and original private link intact.</p>
    <p>Optional mobile alerts keep receipt and overdue counts in this browser to detect changes while your dashboard is visible. Saving offline counts lets anyone using this browser see the last saved counts for up to 24 hours. Use Clear saved counts before sharing a device. The service worker caches only the offline page, its script and two icons.</p>
    <p>Passkeys use your device verification screen. The app stores the credential record and device label. Your fingerprint, face or device PIN stays on your device. If you enable background alerts, we store the encrypted browser subscription and send generic notifications through your browser provider while the session is active. Stop background alerts on the dashboard or sign out.</p>
    <h2>Optional services</h2>
    <p>Enabled email, WhatsApp, voice, banking and payment providers process information needed for their functions. External AI features may send questions, message text or financial summaries to the configured provider. Review prompts before continuing. Owners can enable private AI in Region &amp; privacy.</p>
    <p>Businesses can generate monthly account statements for individual customers. Statement snapshots retain invoice numbers, dates, balances, credits and confirmed payment totals. The system encrypts snapshots and makes PDFs available to the workspace owner.</p>
    <h2>Shared documents and signatures</h2>
    <p>Businesses can store files and agreement versions and share them with a matching verified customer account. Signing records your typed name, verified email, account ID, acceptance text, time and agreement fingerprint. The business can retain signed versions after a share expires. Downloaded copies remain with their recipients. Contact the business about retention or corrections.</p>
    <p>Document contents and signature records are encrypted in the database. Titles, renewal dates, access dates and record associations are stored separately. Keep sensitive information out of titles.</p>
    <h2>History and access</h2>
    <p>Workspace owners manage invitations and permissions. Team records include member email addresses, assignments, internal notes and case activity. Managers can review the team history. Agents can review the history of cases assigned to them.</p>
    <p>Clearing chat removes its session history. It does not delete invoice, audit or report records. Workspace owners can export customer records and redact eligible communication history in Region &amp; privacy. Some transaction records remain linked to invoices for reconciliation.</p>
    <h2>Privacy questions</h2>
    <p>For an account or data enquiry, <a href="{{ route('contact') }}">find the right contact</a>. Avoid sending credentials or payment details.</p>
</article>
@endsection
