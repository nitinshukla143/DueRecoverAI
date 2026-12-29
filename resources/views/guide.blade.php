@extends('layouts.workspace')
@section('title','Getting started')
@section('workspace')
<div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4">
    <div>
        <p class="eyebrow mb-2">{{ $step?'PRACTICE TOUR':'WORKSPACE SETUP' }}</p>
        <h1>{{ $step?'From invoice to receipt':'Getting started' }}</h1>
    </div>
    <a class="btn border" href="{{ route($step?'guide':'dashboard') }}">{{ $step?'Exit tour':'Back to overview' }}</a>
</div>
@if(!$step)
    <section class="panel featured p-4 mb-4">
        <p class="small mb-2">Recommended for {{ $workspace->name }}</p>
        <h2 class="h4">{{ $progress['next'][0] }}</h2>
        <p>{{ $template['tip'] ?? 'Review the balance and any open disputes before deciding whether to follow up.' }}</p>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-primary" href="{{ $progress['next'][1] }}">Continue →</a>
            <a class="btn border" href="{{ route('guide',['step'=>1]) }}">{{ $workspace->tour_completed_at?'Replay tour':'Start practice tour' }}</a>
        </div>
    </section>
    <div class="row g-3">
        <div class="col-lg-7">
            <section class="panel p-4 h-100">
                <h2 class="h5">Setup checklist · {{ $progress['done'] }} of {{ count($progress['checks']) }} complete</h2>
                <ul class="list-unstyled">
                    @foreach($progress['checks'] as $label=>[$done,$url])
                        <li class="border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                            <span>{{ $label }}</span>
                            @if($done)
                                <span class="badge text-bg-success">Complete</span>
                            @elseif($url==='#account-security')
                                <form method="post" action="{{ route('security.save') }}">@csrf<button class="btn btn-outline-primary btn-sm">Send verification link</button></form>
                            @else
                                <a class="btn btn-outline-primary btn-sm" aria-label="{{ $label }}" href="{{ $url }}">Start</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <form method="post" action="{{ route('guide.update') }}">@csrf
                    <input type="hidden" name="workspace" value="{{ $workspace->id }}">
                    <button class="btn btn-link p-0" name="action" value="{{ $workspace->guide_hidden?'show':'hide' }}">{{ $workspace->guide_hidden?'Show checklist on overview':'Hide checklist on overview' }}</button>
                </form>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="panel p-4 h-100">
                <h2 class="h5">{{ $template['label'] ?? 'Invoice templates' }}</h2>
                @if($template)
                    <p>{{ $template['description'] }} · due in {{ $template['days'] }} days</p>
                    <p>Check the suggested terms against your agreement. Nothing is saved until you submit the invoice.</p>
                    <a class="btn btn-outline-primary mb-3" href="{{ route('invoices.create',['template'=>1]) }}">Use invoice template</a>
                @else
                    <p>Choose an industry in Business settings for a suggested description and payment terms.</p>
                @endif
                <a class="d-block" href="{{ route('workspaces.edit',$workspace->id) }}">Choose industry</a>
                <hr>
                <p>Already have a spreadsheet?</p>
                <a href="{{ route('imports') }}">Preview an invoice import</a>
            </section>
        </div>
    </div>
@else
    <section class="panel p-4 p-md-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <strong>Step {{ $step }} of 4</strong><span class="badge text-bg-secondary">Fictional example · no messages sent</span>
        </div>
        <div class="progress mb-4" role="progressbar" aria-label="Practice tour" aria-valuemin="0" aria-valuemax="4" aria-valuenow="{{ $step }}" style="height:7px">
            <div class="progress-bar" style="width:{{ $step*25 }}%"></div>
        </div>
        <div class="row g-4">
            <div class="col-md-5">
                <div class="bg-body-tertiary border rounded-4 p-4">
                    <p class="eyebrow">EXAMPLE-01</p>
                    <strong>Willow Studio</strong>
                    <p>{{ $template['description'] ?? 'Project services' }}</p>
                    <div class="d-flex justify-content-between"><span>Invoice</span><span>{{ $workspace->currency }} 1,000</span></div>
                    <div class="d-flex justify-content-between"><span>Received</span><span>{{ $step===4?'400':'0' }}</span></div>
                    <hr>
                    <strong>Due · {{ $workspace->currency }} {{ $step===4?'600':'1,000' }}</strong>
                </div>
            </div>
            <div class="col-md-7">
                @if($step===1)
                    <h2 class="h4">Check the invoice</h2>
                    <p>Willow Studio owes {{ $workspace->currency }} 1,000. Check the billing contact, currency, amount and agreed due date. You can enter a new customer directly on the invoice.</p>
                @elseif($step===2)
                    <h2 class="h4">Review a reminder</h2>
                    <blockquote class="border-start border-primary ps-3">Hello Willow Studio, could you confirm the payment date for invoice EXAMPLE-01?</blockquote>
                    <p>Check for recent transfers or disputes first. Saving a draft and scheduling delivery are separate decisions.</p>
                @elseif($step===3)
                    <h2 class="h4">What did the customer confirm?</h2>
                    <blockquote class="border-start border-primary ps-3">“We’ll transfer 400 on Friday.”</blockquote>
                    @if(request('answer')==='receipt')
                        <p role="alert" class="alert alert-warning">The transfer has not arrived. Keep the full balance open and try again.</p>
                    @endif
                    <div class="d-flex gap-2 flex-wrap">
                        <a class="btn btn-outline-primary" href="{{ route('guide',['step'=>4,'answer'=>'promise']) }}">A payment promise</a>
                        <a class="btn border" href="{{ route('guide',['step'=>3,'answer'=>'receipt']) }}">A confirmed receipt</a>
                    </div>
                @else
                    <h2 class="h4">Reconcile the partial payment</h2>
                    <p>Correct. The promise left the balance unchanged. On Friday the bank confirms 400. Recording that receipt reduces the outstanding balance to 600.</p>
                    <p>Finishing saves only your tour completion.</p>
                @endif
            </div>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-4 gap-2 flex-wrap">
            <a href="{{ route('guide',$step>1?['step'=>$step-1]:[]) }}">← Back</a>
            @if($step<3)
                <a class="btn btn-primary" href="{{ route('guide',['step'=>$step+1]) }}">Next →</a>
            @elseif($step===4)
                <form method="post" action="{{ route('guide.update') }}">@csrf
                    <input type="hidden" name="workspace" value="{{ $workspace->id }}">
                    <input type="hidden" name="answer" value="promise">
                    <button class="btn btn-primary" name="action" value="complete">Finish practice</button>
                </form>
            @endif
        </div>
    </section>
@endif
@endsection
