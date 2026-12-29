@extends('layouts.workspace')
@section('title','Inventory')
@section('workspace')
@php
    $money = fn($value,$currency) => ($value<0?'−':'').$currency.' '.App\Services\Ledger::format(abs($value),$currency);
@endphp
<header class="d-flex align-items-center gap-3 flex-wrap mb-4">
    <div class="me-auto"><div class="eyebrow">Purchasing & sales · {{ $workspace->currency }}</div><h1>Inventory</h1></div>
    <a href="#catalog" class="btn border">View catalog</a>
    <a href="{{ route('books') }}" class="btn border">Supplier payments</a>
    <a href="#orders" class="btn border">Purchase orders</a>
</header>
@if($low->total())
    <div class="alert alert-warning text-break"><strong>Reorder soon</strong> · {{ $low->pluck('sku')->join(', ') }} {{ $low->withQueryString()->links('pager') }}</div>
@endif
@foreach($stock as $currency=>$value)
    @php
        $billed = $totals->get($currency)?->billed ?? 0;
        $profit = $billed-($totals->get($currency)?->costs ?? 0);
    @endphp
    <div class="row g-2 mb-3">
        @foreach(['Stock value'=>$money($value,$currency),'Billed to date'=>$money($billed,$currency),'Gross profit'=>$money($profit,$currency),'Gross margin'=>$billed?number_format($profit*100/$billed,1).'%':'—'] as $label=>$figure)
            <div class="col-6 col-xl-3"><div class="panel p-3 h-100 text-break"><small>{{ $label }}</small><strong class="d-block fs-5">{{ $figure }}</strong></div></div>
        @endforeach
    </div>
@endforeach
<p>Catalog sales use billed amounts before credits and refunds. Stock uses weighted average cost. Issuing an invoice does not record a payment.</p>
<div class="row g-3">
    @foreach(['item'=>'Add product or service','supplier'=>'Add supplier','purchase'=>'New purchase order','invoice'=>'Issue catalog invoice'] as $action=>$title)
        <div class="col-xl-6">
            <details class="panel p-3" @if(old('action')===$action || (!$catalogRows->total() && $action==='item') || ($action==='purchase' && request()->hasAny(['products_page','suppliers_page'])) || ($action==='invoice' && request()->hasAny(['items_page','customers_page']))) open @endif>
                <summary class="fw-semibold">{{ $title }}</summary>
                <form class="mt-3 d-grid gap-2" method="post" action="{{ route('inventory.store') }}">
                    @csrf
                    <input type="hidden" name="action" value="{{ $action }}">
                    @if(in_array($action,['item','supplier']))
                        <label>Name<input class="form-control" name="name" required maxlength="100"></label>
                        @if($action==='supplier')
                            <label>Contact email (optional)<input class="form-control" name="email" type="email"></label>
                        @else
                            <label>Type<select name="kind" class="form-select"><option value="product">Product</option><option value="service">Service</option></select></label>
                            <label>SKU<input class="form-control" name="sku" maxlength="40" required></label>
                            <label>Selling price ({{ $workspace->currency }})<input class="form-control" name="price" inputmode="decimal" required></label>
                            <label>Product reorder level<input class="form-control" name="reorder_at" type="number" min="0" value="0"></label>
                            <label>Service unit cost (optional)<input class="form-control" name="cost" inputmode="decimal"></label>
                        @endif
                        <button class="btn btn-primary">Save</button>
                    @else
                        @php
                            $buy = $action==='purchase';
                            $choices = $options[$buy?'products':'items'];
                            $contacts = $options[$buy?'suppliers':'customers'];
                        @endphp
                        @foreach(['Contacts'=>$contacts,'Items'=>$choices] as $label=>$picker)
                            @if($picker->hasPages() || $picker->currentPage()>1)
                                <div data-picker="{{ $picker->getPageName() }}">{{ $label }} {{ $picker->withQueryString()->links('pager') }}</div>
                            @endif
                        @endforeach
                        @if(!$choices->count() || !$contacts->count())
                            <p>{{ $buy?'Add a product and a supplier first.':'Add an item and a customer first.' }}</p>
                            @unless($buy)<a href="{{ route('customers') }}">Manage customers</a>@endunless
                        @else
                            <label>{{ $buy?'Supplier':'Customer' }}<select data-options="{{ $contacts->getPageName() }}" required class="form-select" name="{{ $buy?'supplier_id':'customer_id' }}">
                                <option value="">Choose contact</option>
                                @foreach($contacts as $contact)<option value="{{ $contact->id }}">{{ $contact->name }} · {{ $contact->email ?? '' }}</option>@endforeach
                            </select></label>
                            <label>{{ $buy?'Purchase reference':'Invoice number' }}<input name="number" class="form-control" maxlength="50" required></label>
                            @unless($buy)
                                <label>Due date<input class="form-control" type="date" name="due_on" min="{{ $today }}" required></label>
                                @foreach($choices as $choice)
                                    <input type="hidden" name="prices[{{ $choice->id }}]" value="{{ App\Services\Ledger::format($choice->price,$choice->currency,false) }}">
                                @endforeach
                                <small>Issued today. This permanently deducts stock and locks invoice edits.</small>
                            @endunless
                            @for($i=0;$i<4;$i++)
                                <div class="row g-1">
                                    <div class="col-{{ $buy?5:8 }}"><select data-options="{{ $choices->getPageName() }}" aria-label="Item {{ $i+1 }}" class="form-select" name="lines[{{ $i }}][item_id]" @required(!$i)>
                                        <option value="">Item {{ $i+1 }}</option>
                                        @foreach($choices as $item)<option value="{{ $item->id }}">{{ $item->sku }} · {{ $item->name }} {{ $buy?'':$money($item->price,$item->currency) }}</option>@endforeach
                                    </select></div>
                                    <div class="col-{{ $buy?3:4 }}"><input aria-label="Quantity {{ $i+1 }}" class="form-control" name="lines[{{ $i }}][quantity]" placeholder="Qty" type="number" min="1" max="9999" @required(!$i)></div>
                                    @if($buy)<div class="col-4"><input aria-label="Unit cost {{ $i+1 }}" class="form-control" name="lines[{{ $i }}][price]" placeholder="Unit cost" inputmode="decimal" @required(!$i)></div>@endif
                                </div>
                            @endfor
                            <button class="btn btn-primary">{{ $buy?'Create order':'Issue invoice' }}</button>
                        @endif
                    @endif
                </form>
            </details>
        </div>
    @endforeach
</div>
<section class="panel p-3 mt-4" id="catalog">
    <h2 class="h5">Catalog & margins</h2>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Item</th><th>Price</th><th>On hand</th><th>Stock value</th><th>Sold</th><th>Gross profit</th></tr></thead>
        <tbody>
        @forelse($catalogRows as $item)
            @php($sale=$sales->get($item->id))
            <tr><td class="text-break">{{ $item->sku }} · {{ $item->name }}
                    @if($item->currency===$workspace->currency)
                        <details><summary>Update</summary>
                            <form method="post" action="{{ route('inventory.store') }}" style="min-width: 10rem">
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $item->id }}">
                                <label>Price<input class="form-control" required name="price" value="{{ App\Services\Ledger::format($item->price,$item->currency,false) }}"></label>
                                <label>Reorder level<input class="form-control" required name="reorder_at" type="number" min="0" value="{{ $item->reorder_at }}"></label>
                                <button class="btn border" name="action" value="pricing">Save changes</button>
                            </form>
                        </details>
                    @endif
                </td><td>{{ $money($item->price,$item->currency) }}</td>
                <td>{{ $item->kind==='service'?'Service':$item->stock }} @if($item->kind==='product' && $item->stock <= $item->reorder_at)<span class="badge text-bg-warning">Low</span>@endif</td>
                <td>{{ $money($item->stock_value,$item->currency) }}</td><td>{{ $sale->units ?? 0 }}</td><td>{{ $money(($sale->billed??0)-($sale->costs??0),$item->currency) }}</td></tr>
        @empty
            <tr><td colspan="6">Add your first item above. Receive a purchase order to bring products into stock.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $catalogRows->withQueryString()->links('pager') }}
</section>
<section class="panel p-3 mt-4" id="orders">
    <h2 class="h5">Purchase orders</h2>
    @forelse($orders as $order)
        <article class="border-top py-3 text-break">
            <strong>{{ $order->reference }} · {{ $orderSuppliers[$order->supplier_id] }}</strong> · {{ $order->status }} · {{ $order->updated_at }} UTC
            @foreach($lines[$order->id] as $line)
                @php($product=$byId[$line->item_id])
                <div>{{ $product->sku }} × {{ $line->quantity }} at {{ $money($line->unit_price,$product->currency) }}</div>
            @endforeach
            <strong>{{ $money($lines[$order->id]->sum('cost'),$product->currency) }}</strong>
            @if($order->status==='ordered')
                <form class="mt-2" method="post" action="{{ route('inventory.store') }}">@csrf
                    <input type="hidden" name="order_id" value="{{ $order->id }}">
                    <button class="btn btn-primary" name="action" value="receive">Receive all stock</button>
                    <button class="btn border" name="action" value="cancel">Cancel order</button>
                </form>
            @endif
        </article>
    @empty
        <p>No orders yet. Orders stay open until received or cancelled.</p>
    @endforelse
    {{ $orders->withQueryString()->links('pager') }}
</section>
<section class="panel p-3 mt-4">
    <h2 class="h5">Sales history</h2>
    @forelse($history as $line)
        @php($item=$byId[$line->item_id])
        <p class="text-break">{{ $line->issued_on }} · <a href="{{ route('invoices.show',$line->invoice_id) }}">{{ $line->number }}</a> · {{ $item->sku }} × {{ $line->quantity }} · Billed {{ $money($line->unit_price*$line->quantity,$item->currency) }} · Cost {{ $money($line->cost,$item->currency) }}</p>
    @empty
        <p>No catalog sales yet.</p>
    @endforelse
    {{ $history->withQueryString()->links('pager') }}
</section>
<section class="panel p-3 mt-4">
    <h2 class="h5">Suppliers</h2>
    @forelse($supplierRows as $supplier)
        <details class="mb-2 text-break">
            <summary>{{ $supplier->name }} · {{ $supplier->email }}</summary>
            <form method="post" class="d-flex gap-2 align-items-end flex-wrap" action="{{ route('inventory.store') }}">
                @csrf
                <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
                <label>Name<input class="form-control" name="name" required value="{{ $supplier->name }}"></label>
                <label>Email<input class="form-control" name="email" type="email" value="{{ $supplier->email }}"></label>
                <button class="btn border" name="action" value="supplier">Save contact</button>
            </form>
        </details>
    @empty
        <p>Add a supplier to start purchasing.</p>
    @endforelse
    {{ $supplierRows->withQueryString()->links('pager') }}
</section>
@endsection
