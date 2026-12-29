@extends('layouts.workspace')
@section('title','Recovery assistant')
@section('workspace')
@php
    $online = !$workspace->private_ai && filled(config('services.openai.key'));
    $defaultLocale = str_starts_with($workspace->locale,'en') ? 'en' : $workspace->locale;
@endphp
<div class="d-flex gap-3 flex-wrap align-items-center justify-content-between mb-3">
    <div>
        <p class="eyebrow mb-2">{{ $online ? 'OPENAI CONFIGURED' : 'LOCAL MODE' }}</p>
        <h1>{{ $invoice ? 'Recovery assistant' : 'Recovery review' }}</h1>
    </div>
    <a class="btn border" href="{{ $invoice ? route('invoices.show',$invoice->id) : route('invoices') }}">{{ $invoice ? 'View invoice' : 'Choose invoice' }} →</a>
</div>
@if($invoice)
    <div class="panel featured p-4 d-flex flex-wrap gap-3 justify-content-between mb-3 text-break">
        <div><small>Invoice {{ $invoice->number }}</small><div class="fs-5 fw-bold">{{ $invoice->customer }}</div></div>
        <div><small>Balance due · {{ $invoice->due_on }}</small><div class="fs-5 fw-bold">{{ $invoice->currency }} {{ App\Services\Ledger::format($invoice->balance,$invoice->currency) }}</div></div>
    </div>
    <p class="small text-body-secondary">{{ $online ? 'Each OpenAI attempt counts toward your monthly limit even if no draft is saved. Manual review is free. Analyze reply sends the pasted text, currency, balance, date and time zone to OpenAI. Remove sensitive details first.' : 'Local templates and basic dispute keywords are active. Enter promises manually during review.' }} Saving a draft or reply locks invoice edits. Delivery requires separate scheduling.</p>
    <div class="row g-3 mb-4">
        <div class="col-md-5">
            <form class="panel p-4 h-100" method="post" action="{{ route('recovery.store',$invoice->id) }}">
                @csrf
                <input type="hidden" name="kind" value="reminder">
                <h2 class="h5">Payment reminder</h2>
                @if($canRemind)
                    <label class="w-100 my-2">Language
                        <select class="form-select" name="locale">
                            @foreach($languages as $code=>$language)
                                <option value="{{ $code }}" @selected($defaultLocale===$code)>{{ $language }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="small text-body-secondary">Review the wording and figures before using the draft.</p>
                    <button class="btn btn-primary">Draft reminder</button>
                @else
                    <p>{{ $invoice->balance ? 'Reminders paused. Review or resolve the dispute below.' : 'Invoice paid. No reminder needed.' }}</p>
                @endif
            </form>
        </div>
        <div class="col-md-7">
            <form class="panel p-4" method="post" action="{{ route('recovery.store',$invoice->id) }}">
                @csrf
                <input type="hidden" name="kind" value="reply">
                <h2 class="h5">Customer reply</h2>
                <label class="w-100">Received on
                    <input class="form-control" name="received_on" type="date" min="{{ $invoice->issued_on }}" max="{{ $today }}" required value="{{ old('received_on',$today) }}">
                </label>
                <label class="w-100 my-2">Reply text
                    <textarea dir="auto" name="body" class="form-control" maxlength="4000" rows="3" required placeholder="Paste the customer’s reply">{{ old('kind')==='reply' ? old('body') : '' }}</textarea>
                </label>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-primary">{{ $online ? 'Analyze reply' : 'Check keywords' }}</button>
                    <button class="btn border" name="manual" value="1">Review manually</button>
                </div>
            </form>
        </div>
    </div>
@else
    <p>Review drafts, promises and disputes across invoices. Open an invoice to start a new follow-up.</p>
@endif
<h2 class="h5 mt-4">Review &amp; history</h2>
@forelse($entries as $entry)
    @php
        $pending = $entry->state === 'pending';
        $draft = $entry->kind === 'reminder';
        $open = $entry->state === 'confirmed' && !$entry->resolved_at;
        $amount = $entry->amount ? App\Services\Ledger::format($entry->amount,$entry->currency,false) : '';
    @endphp
    <article class="panel p-4 mb-3 text-break">
        <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
            <a class="fw-semibold me-auto" href="{{ route('recovery.invoice',$entry->invoice_id) }}">{{ $entry->number }} · {{ $entry->customer }}</a>
            <span class="badge text-bg-light">{{ $entry->resolved_at ? 'Closed' : ucfirst($entry->state) }}</span>
            @if($entry->disputed && ($pending || $open))<span class="badge text-bg-danger">{{ $pending ? 'Possible dispute' : 'Open dispute' }}</span>@endif
        </div>
        <div class="small text-body-secondary mb-2">
            {{ $draft ? $languages[$entry->locale].' reminder' : 'Reply · '.$entry->received_on }} · {{ $entry->source }}
            @if($entry->tokens !== null) · {{ $entry->tokens }} tokens @endif
        </div>
        @if(!$draft || !$pending)<p dir="auto" style="white-space:pre-wrap">{{ $entry->body }}</p>@endif
        @if($draft && $entry->state==='approved' && $entry->remaining == $entry->balance)
            <a class="btn btn-outline-primary" href="{{ route('communications.create',$entry->id) }}">Schedule follow-ups →</a>
        @endif
        @if($entry->summary)<p class="border-start border-primary border-3 ps-3">{{ $entry->summary }}</p>@endif
        @if($draft && $entry->remaining != $entry->balance)
            <p class="text-danger">Balance changed. Discard this wording and generate a fresh draft.</p>
        @endif
        @if($entry->amount && !$pending && $entry->state!=='dismissed')
            <p class="fw-semibold">{{ $entry->currency }} {{ $amount }} promised by {{ $entry->promised_on }}</p>
            @if($open)
                @if($entry->balance - $entry->remaining >= $entry->amount)
                    <p class="text-success">Receipts cover the promise. Verify the timing and close the review.</p>
                @elseif($entry->promised_on < $today)
                    <p class="text-danger">Missed promise · Check receipts before following up.</p>
                @else
                    <p>Awaiting payment · Check again on {{ $entry->promised_on }}.</p>
                @endif
            @endif
        @endif
        @if($entry->resolution)<p>Closed · {{ $entry->resolution }}</p>@endif
        @if($pending || $open)
            <form method="post" action="{{ route('recovery.review',[$entry->invoice_id,$entry->id]) }}">
                @csrf @method('PATCH')
                @if($open)
                    <label class="w-100">Outcome for this reply
                        <input name="resolution" class="form-control" required maxlength="500" placeholder="Record how the issue or promise was handled">
                    </label>
                    <button class="btn btn-outline-primary mt-3" name="action" value="resolve">Close review</button>
                @else
                    @if($draft)
                        <label class="w-100">Edit draft<textarea class="form-control" dir="auto" name="body" rows="4" maxlength="2000" required>{{ $entry->body }}</textarea></label>
                    @else
                        <div class="row g-2">
                            <label class="col-sm-6">Promised amount ({{ $entry->currency }})
                                <input class="form-control" name="amount" inputmode="decimal" value="{{ $amount }}">
                            </label>
                            <label class="col-sm-6">Promised date
                                <input class="form-control" name="promised_on" type="date" min="{{ $entry->received_on }}" value="{{ $entry->promised_on }}">
                            </label>
                        </div>
                        <p class="small text-body-secondary mt-2">Leave both blank if no commitment was made. This never records a payment.</p>
                        <label><input type="checkbox" class="form-check-input" name="disputed" value="1" @checked($entry->disputed)> Open a dispute and pause reminders</label>
                    @endif
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button class="btn btn-primary" name="action" value="approve">{{ $draft ? 'Approve wording' : 'Confirm review' }}</button>
                        <button class="btn border" name="action" value="dismiss" formnovalidate>Dismiss</button>
                    </div>
                @endif
            </form>
        @endif
    </article>
@empty
    <div class="panel p-4">No recovery activity yet. {{ $invoice ? 'Start with a draft or a customer reply.' : 'Choose an invoice and open Recovery assistant.' }}</div>
@endforelse
{{ $entries->links('pagination::simple-bootstrap-5') }}
@endsection
