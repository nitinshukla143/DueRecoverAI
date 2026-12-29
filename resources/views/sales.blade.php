@extends('layouts.app')
@section('title','Sales pipeline')
@section('content')
<a href="{{ route('admin') }}">← Platform overview</a>
<header class="my-4 d-flex flex-wrap justify-content-between gap-3">
    <div><p class="eyebrow">Super admin</p><h1>Sales pipeline</h1></div>
    <div class="panel p-3">
        @php($total=array_sum($summary['counts']))
        <strong class="fs-4">{{ $total ? round(100*$summary['counts']['won']/$total,1).'%' : '—' }}</strong>
        <span>converted · {{ $summary['counts']['won'] }} of {{ $total }} leads</span>
    </div>
</header>
<nav aria-label="Filter leads by stage" class="row row-cols-2 row-cols-lg-5 g-2 mb-3">
    @foreach(App\Services\SalesPipeline::Stages as $key=>$label)
        <div class="col">
            <a class="panel p-3 d-block text-decoration-none {{ $stage===$key?'border-primary':'' }}" href="{{ route('sales.index',['stage'=>$key]) }}">
                {{ $label }} <strong class="d-block fs-3">{{ $summary['counts'][$key] }}</strong>
                <span class="progress" style="height:5px"><span class="progress-bar" style="width:{{ $total?100*$summary['counts'][$key]/$total:0 }}%"></span></span>
            </a>
        </div>
    @endforeach
</nav>
<div class="d-flex flex-wrap gap-3 mb-4">
    <a href="{{ route('sales.index') }}">All leads</a>
    <span>Sales email · {{ App\Services\SalesPipeline::live()?'Enabled':'Paused' }}</span>
    <details><summary>Lead scoring · {{ $summary['examples'] }} resolved</summary>
        <p>Local Naive Bayes ranks plan and timeline combinations using paid and closed outcomes. Scores require 20 examples and at least five of each outcome. Use scores for review only. Paid means the first confirmed subscription payment followed the request.</p>
    </details>
</div>
@forelse($leads as $lead)
    <article class="panel p-3 p-md-4 mb-3">
        <div class="row gy-3 align-items-center">
            <div class="col-md-4 text-break"><h2 class="h5 mb-1">{{ $lead->name }}</h2>{{ $lead->email }}<small class="d-block text-body-secondary">#{{ $lead->id }} · {{ $lead->created_at }} UTC</small></div>
            <div class="col-md-3"><strong>{{ ucfirst($lead->plan) }}</strong> · {{ ['now'=>'Ready now','month'=>'Within a month','later'=>'Exploring'][$lead->timeline] }}
                <small class="d-block">Follow-up · {{ $lead->delivery }}</small>
            </div>
            <div class="col-md-2"><span class="badge text-bg-{{ $lead->outcome==='won'?'success':'secondary' }}">{{ App\Services\SalesPipeline::Stages[$lead->outcome] }}</span>
                @if(!in_array($lead->outcome,['won','lost']))
                    <small class="d-block mt-1">{{ $summary['scores'] ? 'Score '.$summary['scores'][$lead->plan.'.'.$lead->timeline].'/100' : 'Learning from outcomes' }}</small>
                @endif
            </div>
            <div class="col-md-3">
                @if(!in_array($lead->outcome,['won','lost']))
                    <form method="post" action="{{ route('sales.update',$lead->id) }}" class="d-flex flex-wrap gap-2">
                        @csrf
                        @if($lead->stage==='new')<button class="btn btn-primary btn-sm" name="stage" value="qualified">Qualify</button>
                        @elseif($lead->stage==='qualified')<button class="btn btn-primary btn-sm" name="stage" value="proposal">Publish proposal</button>
                        @endif
                        <button class="btn btn-outline-secondary btn-sm" name="stage" value="lost">Close lead</button>
                    </form>
                @elseif($lead->outcome==='won')First paid {{ $lead->first_paid }} UTC @endif
            </div>
        </div>
    </article>
@empty
    <div class="panel p-4">No leads here yet. Prospects can request a proposal from <a href="{{ route('contact') }}">Contact</a>.</div>
@endforelse
{{ $leads->withQueryString()->links('pager') }}
@endsection
