@extends('layouts.workspace')
@section('title','Collection priorities')
@section('workspace')
@php
    $money = fn($amount) => $currency.' '.App\Services\Ledger::format($amount,$currency);
    $online = !$workspace->private_ai && filled(config('services.openai.key'));
@endphp
<div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-4">
    <div>
        <p class="eyebrow mb-2">DAILY REVIEW · {{ $today }} · {{ $workspace->timezone }}</p>
        <h1 class="mb-0">Collection priorities</h1>
    </div>
    <form class="d-flex align-items-end gap-2" action="{{ route('intelligence') }}">
        <input type="hidden" name="group" value="{{ $group }}">
        <label>Currency
            <select name="currency" class="form-select">
                @foreach($currencies as $option)
                    <option @selected($option===$currency)>{{ $option }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn border">Apply</button>
    </form>
</div>
<section class="panel featured p-4 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h5 m-0">Next 7 days</h2>
        <small>Through {{ $end }} · All open invoices in {{ $currency }}</small>
    </div>
    <div class="row g-3">
        <div class="col-sm-6"><span>Confirmed promises</span><div class="fs-3 fw-bold amount text-break">{{ $money($promised) }}</div></div>
        <div class="col-sm-6"><span>Estimated from payment history</span><div class="fs-3 fw-bold amount text-break">{{ $money($estimated) }}</div></div>
    </div>
    <p class="small mt-3 mb-0">These amounts are still outstanding. Estimates exclude the promised portion of each invoice.</p>
</section>
<details class="small mb-4">
    <summary class="fw-semibold">How priorities and estimates work</summary>
    <p class="mt-2">Follow up on missed promises first, then overdue invoices and those due today. Within each priority, older balances come first, then larger amounts. Review and wait items stay separate.</p>
    <p>Estimates use the median days late across at least three settled, undisputed invoices for the same customer and currency. Early payments count as zero days late. Past estimates, disputes, uncertain payments and open checkouts do not contribute to the seven-day totals. Customers may pay earlier, later or not at all.</p>
    <p>No messages are sent here. {{ $online ? 'Optional AI suggestions use one plan request per attempt. OpenAI receives timing and payment history signals without names, amounts, identifiers or messages.' : 'Local recommendations are active. Optional OpenAI strategy suggestions are offline.' }}</p>
</details>
<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Filter collection priorities">
    @foreach($groups as $key=>$label)
        <a class="btn {{ $key===$group ? 'btn-primary' : 'border' }}" @if($key===$group) aria-current="page" @endif href="{{ route('intelligence',['currency'=>$currency,'group'=>$key]) }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
    @endforeach
</nav>
@if($strategy && !$rows->getCollection()->contains('fingerprint',$strategy['fingerprint']))
    <p role="status" class="alert alert-info">The queue changed. The earlier AI suggestion has been withheld.</p>
@endif
@forelse($rows as $row)
    @if($loop->first || $previous !== $row['group'])
        <h2 class="h5 mt-4 mb-3">{{ $groups[$row['group']] }}</h2>
    @endif
    @php($previous = $row['group'])
    <article class="panel p-3 p-sm-4 mb-3 text-break" id="bill-{{ $row['id'] }}">
        <div class="d-flex align-items-start justify-content-between gap-2 flex-wrap">
            <div>
                <h3 class="h5 mb-1">{{ $row['customer'] }}</h3>
                <a href="{{ route('invoices.show',$row['id']) }}">{{ $row['number'] }}</a>
                <span class="text-body-secondary small"> · Due {{ $row['due'] }}</span>
            </div>
            <div>
                <strong class="fs-5 amount">{{ $money($row['balance']) }}</strong>
                @if($row['days']>0)<div class="small text-danger-emphasis">{{ $row['days'] }} {{ Str::plural('day',$row['days']) }} overdue</div>@endif
            </div>
        </div>
        <div class="mt-3 border-top pt-3">
            <strong class="{{ ['follow'=>'text-primary-emphasis','review'=>'text-warning-emphasis','wait'=>'text-body-secondary'][$row['group']] }}">{{ $row['reason'] }}</strong>
            <p class="mb-2">{{ $row['advice'] }}</p>
            @if($row['promiseDate'] && $row['promised'])
                <p class="mb-2">{{ $money($row['promised']) }} of the promise remains unpaid · {{ $row['promiseDate'] }}</p>
            @endif
            <div class="small text-body-secondary">
                @if(!$row['forecastable'])
                    Payment estimate on hold.
                @elseif($row['promised'] === $row['balance'])
                    The promise covers the remaining balance.
                @elseif($row['expected'])
                    @if($row['expected'] < $today)
                        The typical payment date passed on {{ $row['expected'] }}. No revised date yet.
                    @else
                        Estimated payment of {{ $money($row['estimated']) }} around {{ $row['expected'] }}.
                    @endif
                    Median delay of {{ $row['facts']['median_delay_days'] }} {{ Str::plural('day',$row['facts']['median_delay_days']) }} across {{ $row['facts']['settled_count'] }} settled invoices.
                @else
                    No estimate yet. {{ $row['facts']['settled_count'] }} of 3 required settlements in {{ $currency }}.
                @endif
            </div>
        </div>
        @if(($strategy['fingerprint'] ?? null)===$row['fingerprint'])
            <div class="alert alert-primary mt-3 mb-0" role="status">
                <strong>AI strategy · Review before use</strong>
                <p class="my-2">{{ $strategy['first'] }}</p>
                <p class="m-0">If that does not work, try this next. {{ $strategy['alternative'] }}</p>
            </div>
        @endif
        <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
            <a class="btn {{ $row['group']==='follow' ? 'btn-primary' : 'btn-outline-primary' }}"
                href="{{ $row['route']==='communications' ? route('communications') : route($row['route'],$row['id']) }}">
                {{ $row['route']==='communications' ? 'View communications' : ($row['route']==='invoices.show' ? 'Check invoice' : ($row['group']==='follow' ? 'Open recovery assistant' : 'Review history')) }} →
            </a>
            @if($online && $row['group']==='follow')
                <form method="post" action="{{ route('intelligence.strategy',$row['id']) }}">
                    @csrf
                    <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                    <input type="hidden" name="group" value="{{ $group }}">
                    <input type="hidden" name="page" value="{{ $rows->currentPage() }}">
                    <button class="btn border" title="Shares anonymous payment timing signals with OpenAI">Ask AI · 1 request</button>
                </form>
            @endif
        </div>
    </article>
@empty
    <div class="panel p-4">
        <h2 class="h5">No invoices in this view</h2>
        <a href="{{ route('invoices') }}">View all invoices</a>
    </div>
@endforelse
{{ $rows->withQueryString()->links('pager') }}
@endsection
