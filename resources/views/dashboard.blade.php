@extends('layouts.workspace')
@section('title', 'Overview')
@section('workspace')
@php($sample = request()->boolean('sample'))
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <p class="eyebrow mb-2">{{ App\Services\Regional::date($today) }} · {{ $workspace->timezone }}</p>
        <h1 class="mb-0 text-break">{{ $sample ? 'Sample overview' : $workspace->name }}</h1>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('dashboard', $sample ? [] : ['sample'=>1]) }}">{{ __($sample ? 'Exit sample' : 'Explore sample data') }}</a>
</div>
@if($sample)<div class="alert alert-info">Fictional invoices shown in {{ $workspace->currency }}. These figures are never saved.</div>@endif
@if(!$sample)
    @if($lowStock)
        <div class="alert alert-warning">{{ $lowStock }} product(s) at or below reorder level. <a href="{{ route('inventory') }}">Review inventory</a></div>
    @endif
    @if($renewals)
        <div class="alert alert-warning">{{ $renewals }} document(s) overdue or due for renewal within 30 days. <a href="{{ route('documents',['renewals'=>1]) }}">Review renewals</a></div>
    @endif
    <section class="panel p-3 mb-3" data-mobile-tools data-activity="{{ route('dashboard.activity',['workspace'=>$workspace->id],false) }}" data-key="{{ hash('sha256',auth()->id().':'.$workspace->id.':'.session('account_session.fingerprint')) }}">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-primary" href="{{ route('invoices.create',['quick'=>1]) }}">+ Quick invoice</a>
            <a class="btn border" href="{{ route('invoices') }}">Invoices</a>
            <button type="button" class="btn btn-outline-primary ms-auto" data-install hidden>Install app</button>
        </div>
        <details class="mt-3">
            <summary class="fw-semibold">Mobile alerts &amp; offline access</summary>
            <p class="small mt-2">Install from your browser menu or choose Share → Add to Home Screen. While this dashboard is visible, alerts check for new receipts and increases in overdue invoices every 30 seconds.</p>
            @if(App\Services\MobileAlerts::enabled())
                <button class="btn btn-outline-primary" type="button" data-push="{{ config('services.push.public') }}" data-workspace="{{ $workspace->id }}" disabled>Enable background alerts</button>
                <p class="small mt-2">Background alerts follow this workspace until your session expires or is revoked. Choose one alert mode to avoid duplicates.</p>
            @endif
            <button class="btn border" type="button" data-alerts disabled>Enable alerts</button>
            <p class="small mt-3">Save open, overdue and receipt counts for 24 hours on this device. Anyone using this browser can see them offline. Saving replaces the previous snapshot.</p>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn border" type="button" data-save-counts disabled>Save counts offline</button>
                <button class="btn border" type="button" data-clear-counts>Clear saved counts</button>
            </div>
        </details>
        <div role="status" class="small mt-2" data-mobile-status></div>
    </section>
    @if($progress && $progress['done']<count($progress['checks']))
    <section class="panel p-3 mb-3 d-flex flex-wrap align-items-center gap-3">
        <div class="me-auto">
            <a href="{{ route('guide') }}" class="fw-semibold">Setup checklist · {{ $progress['done'] }} of {{ count($progress['checks']) }} complete</a>
            <div class="progress mt-2" role="progressbar" aria-label="Workspace setup" aria-valuenow="{{ $progress['done'] }}" aria-valuemin="0" aria-valuemax="{{ count($progress['checks']) }}" style="height:6px">
                <div class="progress-bar" style="width:{{ 100*$progress['done']/count($progress['checks']) }}%"></div>
            </div>
        </div>
        @if($stats->isEmpty())
            <a class="btn btn-outline-primary" href="{{ route('guide',['step'=>1]) }}">Try the practice tour</a>
        @else
            <a class="btn btn-outline-primary" href="{{ $progress['next'][1] }}">{{ $progress['next'][0] }}</a>
        @endif
        <form action="{{ route('guide.update') }}" method="post">@csrf
            <input type="hidden" name="workspace" value="{{ $workspace->id }}">
            <button name="action" value="hide" class="btn btn-link btn-sm">Hide checklist</button>
        </form>
    </section>
    @endif
    @if($stats->isEmpty())
    <section class="panel p-4 mb-4">
        <p class="eyebrow">Get started · Workspace ready</p>
        <h2 class="h3">Who still owes you money?</h2>
        <p>Add one invoice and its customer together. Then review the balance and prepare a reminder before deciding whether to send it.</p>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="{{ route('invoices.create') }}">Add my first invoice</a>
            <a class="btn btn-outline-primary" href="{{ route('imports') }}">Import invoices</a>
        </div>
    </section>
    @else
    <section class="panel p-3 mb-3">
        <h2 class="h5">Today’s collections</h2>
        @foreach($stats as $stat)
        <div class="d-flex flex-wrap justify-content-between gap-2 py-1">
            <span>{{ $stat->currency }} · {{ $stat->late_count }} past due · {{ $stat->open_count }} open</span>
            <a href="{{ route('intelligence',['currency'=>$stat->currency]) }}">Review priorities →</a>
        </div>
        @endforeach
        <a class="small" href="{{ route('weekly') }}">Review this week’s receipts and reminders</a>
    </section>
    <div class="overview-tools mb-4">
        <a class="btn btn-primary" href="{{ route('invoices.create') }}">+ {{ __('New invoice') }}</a>
        <a class="btn border" href="{{ route('customers') }}">{{ __('Add customer') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('copilot') }}">{{ __('Financial copilot') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('intelligence') }}">{{ __('Collection priorities') }}</a>
        <a class="btn border" href="{{ route('command') }}">{{ __('Command Center') }}</a>
        <a class="btn border" href="{{ route('analytics') }}">{{ __('View analytics') }} →</a>
    </div>
    @endif
    @foreach($stats as $stat)
        <div class="row g-3 mb-4">
            @foreach([['Outstanding',$stat->outstanding,$stat->open_count.' '.__('open')],['Overdue',$stat->overdue,$stat->late_count.' '.__('past due')],['Verified receipts',$stat->paid,$stat->receipts.' '.__(Str::plural('payment',(int)$stat->receipts))]] as [$label,$amount,$note])
                <div class="col-md-4">
                    <div class="panel overview-total h-100 p-3 {{ $loop->first ? 'featured' : '' }}">
                        <div>{{ __($label) }}</div>
                        <div class="fs-4 fw-bold text-break my-2 amount">{{ $stat->currency }} {{ App\Services\Regional::money($amount,$stat->currency) }}</div>
                        <small>{{ $note }}</small>
                        @if($label === 'Outstanding' && $stat->outstanding > 0)
                            <div class="mt-2 small">
                                <progress class="w-100" aria-label="Overdue share of outstanding balance" value="{{ $stat->overdue }}" max="{{ $stat->outstanding }}"></progress>
                                {{ number_format(100 * $stat->overdue / $stat->outstanding, 1) }}% {{ __("overdue") }}
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($stat->late_count)
            <details class="panel p-3 mb-4">
                <summary class="fw-semibold">{{ __('Overdue balances by age') }} · {{ $stat->currency }}</summary>
                <div class="row gy-2 mt-1">
                    @foreach(['1–30 days'=>$stat->recent,'31–60 days'=>$stat->middle,'61+ days'=>$stat->oldest] as $age=>$value)
                        <div class="col-sm-4">{{ $age }}<br><strong>{{ App\Services\Regional::money($value,$stat->currency) }}</strong></div>
                    @endforeach
                </div>
            </details>
        @endif
    @endforeach
    @if($cashAlerts)
        <a class="alert alert-warning d-block" href="{{ route('cash.plan') }}">{{ $workspace->currency }} · {{ $cashAlerts[0] }} View cash plan →</a>
    @endif
    @foreach($stats as $risk)
        @if($risk->middle || $risk->oldest)
            <a class="alert alert-warning d-block" href="{{ route('copilot',['currency'=>$risk->currency]) }}">{{ $risk->currency }} {{ App\Services\Regional::money($risk->middle+$risk->oldest,$risk->currency) }} · {{ __('Over 30 days overdue') }} →</a>
        @endif
    @endforeach
    @if($voiceReviews)
        <a class="alert alert-warning d-block" href="{{ route('voice',['review'=>1]) }}">{{ $voiceReviews }} · Voice calls awaiting human review →</a>
    @endif
    @if($latePlans)
        <a class="alert alert-warning d-block" href="{{ route('negotiations',['filter'=>'missed']) }}">{{ $latePlans }} {{ Str::plural('plan',$latePlans) }} with missed installments →</a>
    @endif
    @if($requests)
        <a class="alert alert-info d-block" href="{{ route('negotiations',['filter'=>'requested']) }}">{{ $requests }} payment {{ Str::plural('request',$requests) }} awaiting review →</a>
    @endif
    @if($alerts->waiting)
        <a class="alert alert-warning d-block" href="{{ route('team.board',[$workspace->id,'filter'=>'escalated']) }}">{{ $alerts->waiting }} {{ __('awaiting escalation review') }} · {{ $alerts->late }} {{ __('past deadline') }} →</a>
    @endif
    @if($recovery->awaiting || $recovery->disputes || $recovery->missed)
        <a href="{{ route('recovery') }}" class="panel d-flex align-items-center gap-3 flex-wrap p-3 mb-4 text-decoration-none">
            <strong class="me-auto">{{ __('Recovery review') }} →</strong>
            <span class="text-body">{{ $recovery->awaiting }} {{ __('pending') }}</span>
            @if($recovery->missed)<span class="text-danger">{{ $recovery->missed }} {{ __('missed') }}</span>@endif
            <span class="text-body">{{ $recovery->disputes }} {{ __(Str::plural('dispute flag', (int) $recovery->disputes)) }}</span>
        </a>
    @endif
    @if($stats->contains(fn($row)=>$row->currency!==$workspace->currency))
        <section class="panel p-3 mb-4">
            <h2 class="h5">{{ __('Estimated outstanding') }} · {{ $workspace->currency }}</h2>
            @foreach($stats as $row)
                @php($fx=$rates->get($row->currency))
                <div class="d-flex gap-2 justify-content-between flex-wrap border-top py-2">
                    <span>{{ $row->currency }} {{ App\Services\Regional::money($row->outstanding,$row->currency) }}</span>
                    @if($row->currency===$workspace->currency)
                        <span>{{ __('Base currency') }}</span>
                    @elseif($fx)
                        <strong>≈ {{ $workspace->currency }} {{ App\Services\Regional::money(App\Services\Regional::convert($row->outstanding,$row->currency,$workspace->currency,(string)$fx->rate),$workspace->currency) }} · {{ App\Services\Regional::date($fx->effective_on) }}</strong>
                    @else
                        <a href="{{ route('regional') }}">{{ __('Add exchange rate') }}</a>
                    @endif
                </div>
            @endforeach
            <a href="{{ route('regional') }}">{{ __('Exchange rates') }}</a>
        </section>
    @endif
@endif
@if($sample || $stats->isEmpty())
<div class="row g-3 mb-4">
    @foreach([['Outstanding','12,400','8 open invoices'],['Overdue','3,200','2 past due'],['Verified receipts','5,600','4 payments']] as [$label,$amount,$note])
        <div class="col-md-4">
            <div class="panel h-100 p-4 {{ $loop->first ? 'featured' : '' }}">
                <div>{{ __($label) }}</div>
                <div class="fs-2 fw-bold mt-2"><small class="fs-6">{{ $workspace->currency }}</small> {{ $sample ? $amount : '—' }}</div>
                <small>{{ $sample ? $note : 'No activity' }}</small>
            </div>
        </div>
    @endforeach
</div>
@endif
<section class="panel p-4">
    <h2 class="h5 fw-bold">{{ __('Payment follow-ups') }}</h2>
    @if($sample)
        <p class="text-body-secondary small">Overdue invoices · Promises do not reduce the balance.</p>
        @foreach([['Northstar Studio','Payment promised','2,000'],['Atlas Works','Awaiting reply','1,200']] as [$name,$status,$balance])
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 border-top">
                <strong>{{ $name }}</strong>
                <span class="badge rounded-pill text-bg-light p-2">{{ $status }}</span>
                <span>{{ $workspace->currency }} {{ $balance }}</span>
            </div>
        @endforeach
    @elseif($stats->isNotEmpty())
        <p class="text-body-secondary">{{ __('Open invoices by earliest due date') }}</p>
        @forelse($pending as $invoice)
            @include('invoice-row')
        @empty
            <p>All invoices have been paid.</p>
        @endforelse
    @else
        <p class="mt-3">Your open invoices will appear here, ordered by due date.</p>
    @endif
</section>
@endsection
