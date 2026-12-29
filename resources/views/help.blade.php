@extends('layouts.app')
@section('title','Help center')
@section('description','Find help with account access, invoice payments, reminders, imports and billing in DueRecover AI.')
@section('content')
<header class="page-intro"><p class="eyebrow">Help center</p><h1>What do you need <span>help with?</span></h1><p>Search for team access, invoice filters or stock, or <a href="{{ route('demo') }}">watch the product tour</a>.</p></header>
<section class="reading-column">
    <form method="get" action="{{ route('help') }}" class="d-flex gap-2 flex-wrap">
        <input class="form-control flex-grow-1 w-auto" type="search" name="q" maxlength="100" placeholder="Search help articles" aria-label="Search help articles" value="{{ $term }}">
        <button class="btn btn-primary">Search</button>
        @if($term!=='')<a class="btn border" href="{{ route('help') }}">Clear</a>@endif
    </form>
    @if(!$articles)<p class="mt-3">No matching articles. Try a shorter keyword or contact support.</p>@endif
    @auth<a class="btn btn-outline-primary mt-3" href="{{ route('support') }}">Open workspace support</a>@endauth
    @foreach($articles as $group=>$questions)
        <h2 class="h4 fw-bold mt-5">{{ $group }}</h2>
        @foreach($questions as $question=>$answer)
            <details class="faq-item" @if($term!=='') open @endif><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
        @endforeach
    @endforeach
    <div class="d-flex gap-3 flex-wrap mt-4"><a class="btn btn-primary" href="{{ route('contact') }}">Contact support</a>@guest<a class="btn border" href="{{ route('password.request') }}">Reset password</a>@endguest</div>
</section>
@endsection
