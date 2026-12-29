@extends('layouts.app')
@section('title','Users & security')
@section('content')
<header class="d-flex align-items-center flex-wrap gap-3 mb-4">
    <div class="me-auto"><a href="{{ route('admin') }}">Platform overview</a><h1>Users & security</h1></div>
    <a class="btn border" href="{{ route('admin.users',['flagged'=>1]) }}#events">Flagged activity</a>
    <a class="btn border" href="{{ route('admin.users') }}">All users</a>
</header>
<details class="panel p-3 mb-3">
    <summary class="fw-semibold">Create a standard user</summary>
    <p class="mt-2">The new user sets their password through Forgot password. Confirm reset mail is working first. Owners assign workspace roles in Team.</p>
    <form method="post" action="{{ route('admin.users.store') }}" class="row g-2 align-items-end">
        @csrf
        <label class="col-lg-3">Name<input required name="name" maxlength="100" class="form-control"></label>
        <label class="col-lg-3">Email<input required name="email" type="email" class="form-control"></label>
        <label class="col-lg-4">Your admin password<input required name="password" type="password" autocomplete="current-password" class="form-control"></label>
        <div class="col-lg-2"><button name="action" value="create" class="btn btn-primary">Create user</button></div>
    </form>
</details>
<section class="panel p-3 mb-4">
    <form class="d-flex gap-2 mb-3" action="{{ route('admin.users') }}"><input type="search" aria-label="Search by name or email" name="q" value="{{ $term }}" placeholder="Search name or email" class="form-control"><button class="btn border">Search</button></form>
    <p>{{ $users->total() }} accounts · Suspension blocks sign-in across the entire platform. Scheduled business processes continue.</p>
    @foreach($users as $person)
        <article class="border-top py-3">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <div class="me-auto text-break"><strong>{{ $person->name }}</strong> · #{{ $person->id }}<br>{{ $person->email }}</div>
                <span class="badge text-bg-{{ $person->suspended_at?'danger':'success' }}">{{ $person->suspended_at?'Suspended':($person->can('super-admin')?'Super admin':'Active') }}</span>
                <a class="btn border" href="{{ route('admin.users',['user'=>$person->id]) }}#events">History</a>
            </div>
            @unless($person->can('super-admin') || $person->is(auth()->user()))
                <details class="mt-2">
                    <summary>Manage access</summary>
                    <form class="mt-2 d-flex flex-wrap align-items-end gap-2" method="post" action="{{ route('admin.users.store') }}">
                        @csrf
                        <input type="hidden" name="user" value="{{ $person->id }}">
                        <label>Your admin password<input required type="password" autocomplete="current-password" name="password" class="form-control"></label>
                        @if($person->suspended_at)
                            <button class="btn btn-primary" name="action" value="activate">Reactivate account</button>
                        @else
                            <button class="btn border" name="action" value="revoke">End all sessions</button>
                            <button class="btn btn-outline-danger" name="action" value="suspend">Suspend account</button>
                        @endif
                    </form>
                </details>
            @endunless
        </article>
    @endforeach
    {{ $users->withQueryString()->links('pager') }}
</section>
<section class="panel p-3" id="events">
    <h2 class="h4">{{ request()->boolean('flagged')?'Flagged activity':'Sign-ins and security events' }}</h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Time (UTC)</th><th>Account</th><th>Event</th><th>Address</th><th>Browser</th></tr></thead>
        <tbody>
        @forelse($events as $entry)
            <tr><td>{{ $entry->created_at }}</td><td>{{ $entry->email }}</td><td>@if($entry->flagged)<span class="badge text-bg-warning">Review</span> @endif{{ $entry->event }}</td><td>{{ $entry->address }}</td><td class="text-break">{{ $entry->agent }}</td></tr>
        @empty
            <tr><td colspan="5">No matching activity.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $events->fragment('events')->links('pager') }}
</section>
@endsection
