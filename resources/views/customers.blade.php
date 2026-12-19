@extends('layouts.workspace')
@section('title', 'Customers')
@section('workspace')
<h1>{{ __('Customers') }}</h1>
<form class="panel row g-3 mx-0 p-3 pb-4 my-4" method="post" action="{{ $editing ? route('customers.update',$editing->id) : route('customers.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif
    <h2 class="fs-5">{{ $editing ? 'Edit customer' : 'Add customer' }}</h2>
    <label class="col-md-4">{{ __('Customer name') }}<input class="form-control" name="name" required value="{{ old('name',$editing?->name) }}"></label>
    <label class="col-md-5">{{ __('Email') }}<input class="form-control" type="email" name="email" required value="{{ old('email',$editing?->email) }}"></label>
    <label class="col-md-3">{{ __('Phone (optional)') }}<input class="form-control" name="phone" type="tel" value="{{ old('phone',$editing?->phone) }}"></label>
    <label class="col-12"><input class="form-check-input" type="checkbox" name="whatsapp_opt_in" value="1" @checked(old('whatsapp_opt_in',$editing?->whatsapp_opt_in))> Customer consented to WhatsApp invoice reminders at this number (include + and country code).</label>
    <div class="d-flex gap-3 align-items-center">
        <button class="btn btn-primary">{{ __('Save customer') }}</button>
        @if($editing)<a href="{{ route('customers') }}">{{ __('Cancel') }}</a>@endif
    </div>
</form>
<section class="panel p-4">
    <h2 class="fs-5 mb-3">{{ __('Directory') }} · {{ $customers->total() }}</h2>
    @forelse($customers as $customer)
        <div class="d-flex gap-3 align-items-center flex-wrap border-top py-3">
            <div class="me-auto text-break"><strong>{{ $customer->name }}</strong><div class="small text-body-secondary">{{ $customer->email }} {{ $customer->phone }}</div></div>
            <a href="{{ route('agency',['customer'=>$customer->id]) }}">{{ __('Client portal') }}</a>
            <a href="{{ route('regional',['customer'=>$customer->id]) }}">{{ __('Consent') }}</a>
            <a href="{{ route('invoices.create',['customer'=>$customer->id]) }}">{{ __('New invoice') }}</a>
            <a href="{{ route('customers.edit',$customer->id) }}">{{ __('Edit') }}</a>
            <form action="{{ route('customers.destroy',$customer->id) }}" method="post" data-confirm="Delete this customer?">
                @csrf @method('DELETE')
                <button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
            </form>
        </div>
    @empty
        <p>Add your first customer above or <a href="{{ route('imports') }}">import invoices</a>.</p>
    @endforelse
    {{ $customers->links('pagination::simple-bootstrap-5') }}
</section>
@endsection
