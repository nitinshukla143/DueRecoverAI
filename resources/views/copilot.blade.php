@extends('layouts.workspace')
@section('title','Financial copilot')
@section('workspace')
@php($money=fn($amount)=>$currency.' '.App\Services\Regional::money($amount,$currency))
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-2">{{ $today }} · {{ $workspace->timezone }}</p>
        <h1 class="mb-0">{{ __('Financial copilot') }}</h1>
    </div>
    <form method="get" action="{{ route('copilot') }}" class="d-flex gap-2">
        <select name="currency" aria-label="Currency" class="form-select">
            @foreach($currencies as $code)<option @selected($currency===$code)>{{ $code }}</option>@endforeach
        </select>
        <button class="btn border">Refresh</button>
    </form>
</div>
<section class="panel p-4 mb-4">
    <form method="post" action="{{ route('copilot.run') }}">
        @csrf
        <input type="hidden" name="currency" value="{{ $currency }}">
        <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
            <label class="h5 mb-0 me-auto" for="question">Ask about your receivables</label>
            <span class="badge text-bg-light">Read only · {{ $currency }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <input id="question" class="form-control flex-fill w-auto" name="question" required maxlength="300" autocomplete="off" value="{{ $question }}" placeholder="How much is overdue?">
            <button name="action" value="ask" class="btn btn-primary px-4">Ask locally</button>
        </div>
        <p class="small text-body-secondary my-2">For a local lookup, ask “How much does [customer name] owe?” Keep personal details out of AI questions.</p>
        @if($online)
            <details class="mb-2"><summary>Interpret with AI</summary>
                <label class="d-block my-2"><input class="form-check-input" name="consent" type="checkbox" value="1"> Send only my question and metric examples to OpenAI. Uses one AI request.</label>
                <button name="action" value="interpret" class="btn btn-outline-primary">Ask AI</button>
            </details>
        @endif
    </form>
    @if($answer)
        <div role="status" class="mt-3 border-start border-primary border-3 ps-3">
            <div class="small text-body-secondary">{{ $external?'AI interpretation':'Local match' }} · {{ $caption }}</div>
            <div class="fs-5 fw-semibold mt-1 text-break">{{ $answer }}</div>
        </div>
    @endif
    <div class="d-flex flex-wrap gap-2 mt-3">
        @foreach($examples as $key=>$example)
            @if($loop->index===4)<details class="w-100"><summary class="small">More questions</summary><div class="d-flex gap-2 flex-wrap mt-2">@endif
            <form method="post" action="{{ route('copilot.run') }}">
                @csrf
                <input type="hidden" name="action" value="ask">
                <input type="hidden" name="currency" value="{{ $currency }}">
                <button class="btn btn-sm rounded-pill {{ $intent===$key?'btn-primary':'border' }}" name="question" value="{{ $example }}">{{ $example }}</button>
            </form>
            @if($loop->last)</div></details>@endif
        @endforeach
    </div>
</section>
<div class="row g-3 mb-4">
    @foreach(['Outstanding','Overdue','30-day forecast'] as $label)
        <div class="col-md-4"><div class="panel p-3 h-100 {{ $loop->first?'featured':'' }}">
            <div>{{ $label }}</div><strong class="fs-4 text-break">{{ $money($metrics[$label]) }}</strong>
        </div></div>
    @endforeach
</div>
<section class="panel p-4 mb-4">
    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
        <h2 class="h5 mb-0 me-auto">Revenue risk alerts</h2><span class="badge text-bg-light">{{ count($risks) }} active</span>
    </div>
    <p class="small text-body-secondary">These workspace balances can overlap. Each alert shows potential exposure.</p>
    @forelse($risks as $label=>$amount)
        <div class="border-top py-2 d-flex flex-wrap gap-2 justify-content-between">
            <span>{{ $label }}</span><strong class="text-break">{{ $money($amount) }}</strong>
        </div>
    @empty
        <p class="mb-0">No alert thresholds reached.</p>
    @endforelse
</section>
<section class="panel p-4 mb-4">
    <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h5 mb-0 me-auto">Collection strategy</h2>
        <a href="{{ route('intelligence',['currency'=>$currency]) }}">All priorities →</a>
    </div>
    <p>{{ $groups['follow']??0 }} eligible · {{ $groups['review']??0 }} need review · {{ $groups['wait']??0 }} on pause</p>
    @foreach(['Follow up'=>$steps,'Review first'=>$review] as $label=>$items)
        @foreach($items as $row)
            <div class="border-top pt-3 text-break">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a class="me-auto fw-semibold" href="{{ route('invoices.show',$row['id']) }}">{{ $row['number'] }} · {{ $row['customer'] }}</a>
                    <strong>{{ $money($row['balance']) }}</strong>
                </div>
                <div class="small mt-2 text-body-secondary">{{ $label }} · {{ $row['reason'] }}</div>
                <p>{{ $row['advice'] }}</p>
            </div>
        @endforeach
    @endforeach
    @if($steps->isEmpty() && $review->isEmpty())<p>No follow-up or review is due.</p>@endif
</section>
<details class="panel p-4 mb-4" @if($intent==='customers') open @endif>
    <summary class="fw-semibold">Largest customer balances</summary>
    @forelse($customers as $customer)
        <div class="d-flex gap-2 justify-content-between flex-wrap text-break pt-2"><span>{{ $customer['name'] }}</span><strong>{{ $money($customer['balance']) }}</strong></div>
    @empty<p>No open balances.</p>@endforelse
</details>
<section class="panel p-4">
    <h2 class="h5">Executive report</h2>
    <p>Forecast through {{ $end }} includes {{ $money($metrics['Promises and installments']) }} in commitments and {{ $money($metrics['Estimated remainder']) }} in estimates. Neither is a receipt.</p>
    <form method="post" action="{{ route('copilot.run') }}">
        @csrf
        <input type="hidden" name="currency" value="{{ $currency }}">
        <button class="btn btn-primary" name="action" value="report">Download summary PDF</button>
        <a class="btn border" href="{{ route('analytics',['currency'=>$currency]) }}">View analytics</a>
        @if($online)
            <label class="d-block my-3"><input type="checkbox" name="consent" value="1" class="form-check-input"> Send aggregate figures, currency, risk labels and counts to OpenAI for commentary. Uses one AI request.</label>
            <button name="action" value="brief" class="btn btn-outline-primary">Generate AI report PDF</button>
        @else
            <p class="small text-body-secondary mt-3 mb-0">Local mode. AI commentary requires an OpenAI key and workspace permission.</p>
        @endif
    </form>
</section>
@endsection
