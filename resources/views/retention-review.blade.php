@extends('layouts.app')
@section('title','Subscription email')
@section('content')
<section class="panel p-4">
<h1 class="h3">{{ $notice->name }}</h1>
<p>Review the latest billing status in this workspace. Opening Billing records your review and switches the active workspace. No payment will be taken.</p>
<form method="post" action="{{ route('retention.open',$notice->reference) }}" class="d-flex gap-2 flex-wrap">@csrf
<button class="btn btn-primary" name="action" value="review">Review billing</button>
<button class="btn btn-outline-secondary" name="action" value="stop">Stop subscription emails</button>
</form>
</section>
@endsection
