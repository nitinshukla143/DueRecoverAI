@extends('layouts.app')
@section('title',$title.' dashboard')
@section('content')
<header class="d-flex align-items-center flex-wrap gap-3 mb-4">
    <div class="me-auto text-break"><a href="{{ route('team') }}">My teams</a> · {{ $business->name }}<h1>{{ $title }} dashboard</h1></div>
    <a class="btn border" href="{{ route('security') }}">Account security</a>
</header>
@if(in_array('create_customer',$permissions,true))
    <details class="panel p-3 mb-3" @if($errors->any()) open @endif>
        <summary class="fw-semibold">Add a customer</summary>
        <form class="row g-3 align-items-end" method="post" action="{{ route('team.customer',$business->id) }}">
            @csrf
            <label class="col-md-5">Name<input class="form-control" name="name" required></label>
            <label class="col-md-5">Email<input type="email" name="email" class="form-control" required></label>
            <div class="col-md-2"><button class="btn btn-primary">Add</button></div>
        </form>
    </details>
@endif
@foreach($sections as $key=>$rows)
    <section class="panel p-3 mb-3" id="{{ $key }}">
        <h2 class="h4">{{ ['customers'=>'Customers','orders'=>'Purchase orders','invoices'=>'Invoice balances','receipts'=>'Verified receipts','stock'=>'Stock levels','tickets'=>'Support tickets'][$key] }}</h2>
        @if($rows->isEmpty())
            <p>No records on this page.</p>
        @else
            <div class="table-responsive"><table class="table">
                <thead><tr>@foreach(array_keys((array)$rows->first()) as $column)<th>{{ ucfirst(str_replace('_',' ',$column)) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach($rows as $row)
                    <tr>@foreach($row as $column=>$value)
                        <td class="text-break">{{ in_array($column,['amount','balance'],true)?App\Services\Ledger::format($value,$row->currency):$value }}
                        @if($column==='stock' && $value<=$row->reorder_at)<span class="badge text-bg-warning">Low</span>@endif</td>
                    @endforeach</tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
        {{ $rows->fragment($key)->links('pager') }}
    </section>
@endforeach
@endsection
