@extends('layouts.workspace')
@section('title','Weekly review')
@section('workspace')
<p class="eyebrow">{{ $window[0] }} – {{ $today }} · {{ $workspace->timezone }}</p>
<h1>Last seven days</h1>
<a href="{{ route('receivables.summary') }}">View current all-time balances as JSON</a>
<div class="row g-3 my-2">
    <div class="col-lg-7"><section class="panel p-4 h-100">
        <h2 class="h5">Recorded receipts</h2>
        @forelse($receipts as $row)
            <p class="fs-4 fw-bold">{{ $row->currency }} {{ App\Services\Ledger::format($row->amount,$row->currency) }} <small class="fs-6 fw-normal">· {{ $row->receipts }} receipts</small></p>
        @empty
            <p>No receipts recorded this week.</p>
        @endforelse
        <small>All recorded payments by payment date. These totals exclude promises and do not attribute payments to reminders.</small>
    </section></div>
    <div class="col-lg-5"><section class="panel p-4 h-100">
        <h2 class="h5">Reminders due this week</h2>
        @forelse($messages as $state=>$number)<div class="d-flex justify-content-between"><span>{{ ucfirst($state) }}</span><strong>{{ $number }}</strong></div>
        @empty<p>No scheduled reminders were due.</p>@endforelse
        <a href="{{ route('communications') }}">Check delivery history</a>
    </section></div>
</div>
<section class="panel p-4 my-4">
    <h2 class="h5">Open disputes today · {{ $holds }}</h2>
    <a href="{{ route('intelligence',['group'=>'review']) }}" class="btn btn-outline-primary">Review holds</a>
    <a href="{{ route('intelligence',['group'=>'follow']) }}" class="btn btn-primary">See who needs a reminder</a>
</section>
<form method="post" class="panel p-4" action="{{ route('growth.store') }}">@csrf
    <input type="hidden" name="kind" value="feedback">
    <label class="w-100">What would save you time next week?
        <textarea name="message" maxlength="500" class="form-control my-2" required></textarea>
    </label>
    <p class="small">Visible to platform support. Leave out personal and payment details.</p>
    <button class="btn btn-outline-primary">Share feedback</button>
</form>
@endsection
