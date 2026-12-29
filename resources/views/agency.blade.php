@extends('layouts.workspace')
@section('title','Agency & workspaces')
@section('workspace')
@php
    $scope=$customer?->name ?? $workspace->name;
    $url=session('client_url_'.$workspace->id);
@endphp
<div class="d-flex flex-wrap gap-3 align-items-center mb-4">
    <div class="me-auto">
        <p class="eyebrow mb-2">{{ ucfirst($portfolio['plan']) }} · {{ $portfolioRows->total() }} / {{ $portfolio['limit'] }} workspaces</p>
        <h1 class="mb-0">{{ __('Agency & workspaces') }}</h1>
    </div>
    @if($portfolio['primary']===$workspace->id)<a class="btn btn-outline-primary" href="{{ route('agency.revenue') }}">Agency revenue</a><a href="{{ route('billing') }}" class="btn border">Reseller plans →</a>@endif
    @if(!$customer && $portfolioRows->total()<$portfolio['limit'])<a class="btn btn-primary" href="#new-business">+ New business</a>@endif
</div>
@if(!$customer)
<section class="panel p-4 mb-4">
    <h2 class="h5">Business portfolio</h2>
    <p class="small text-body-secondary">Switching changes the active business across this session. Refresh other tabs before making changes.</p>
    @foreach($portfolioRows as $business)
        <div class="d-flex align-items-center flex-wrap gap-3 py-3 border-top text-break">
            <div class="me-auto">
                <strong>{{ $business->name }}</strong>
                @if($business->id===$portfolio['primary'])<span class="badge text-bg-light">Billing home</span>@endif
                <div class="small text-body-secondary">#{{ $business->id }} · {{ $business->currency }} · {{ $counts[$business->id]??0 }} customers @if($business->agency_reference) · {{ $business->agency_reference }} @endif</div>
            </div>
            @if($business->agency_fee)<span>{{ $business->fee_currency }} {{ App\Services\Regional::money($business->agency_fee,$business->fee_currency) }}/mo</span>@endif
            @if($business->id===$workspace->id)
                <span class="badge text-bg-success">Active</span>
            @else
                <form method="post" action="{{ route('agency.activate',$business->id) }}">@csrf<button class="btn btn-outline-primary btn-sm">Switch</button></form>
            @endif
        </div>
    @endforeach
    {{ $portfolioRows->withQueryString()->links('pager') }}
    @foreach($fees as $code=>$amount)
        <div class="border-top pt-3 d-flex justify-content-between gap-2 flex-wrap"><span>Monthly client fees · {{ $code }}</span><strong>{{ $code }} {{ App\Services\Regional::money($amount,$code) }}</strong></div>
    @endforeach
    @if($portfolioRows->total()>=$portfolio['limit'])<p class="small mt-3 mb-0">Workspace limit reached. Open Billing in the billing home to review plan options.</p>@endif
</section>
<section class="panel p-4 mb-4 text-break">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <h2 class="h5 mb-0">Brand &amp; client settings</h2>
        <a href="{{ route('team.board',$workspace->id) }}">Manage team →</a>
    </div>
    <div class="border rounded-4 p-3 mb-3 d-flex gap-3 align-items-center">
        @include('brand-mark')
        <div><strong>{{ $workspace->brand_name??$workspace->name }}</strong><div class="small text-body-secondary">{{ $workspace->brand_email??'Client portal preview' }}</div></div>
    </div>
    <form class="row g-3" method="post" enctype="multipart/form-data" action="{{ route('agency.settings') }}">
        @csrf @method('PUT')
        <label class="col-sm-5">Display name<input class="form-control" name="brand_name" maxlength="80" value="{{ old('brand_name',$workspace->brand_name??Str::limit($workspace->name,80,'')) }}" required></label>
        <label class="col-sm-5">Support email<input type="email" class="form-control" name="brand_email" value="{{ old('brand_email',$workspace->brand_email) }}"></label>
        <label class="col-sm-2">Accent<input type="color" class="form-control form-control-color w-100" name="brand_color" value="{{ $workspace->brand_color }}" required></label>
        <label class="col-sm-6">Logo · PNG or JPEG<input type="file" accept="image/png,image/jpeg" name="logo" class="form-control"><small>Up to 256 KB and 1200 × 600 pixels.</small></label>
        <label class="col-sm-6">Tagline<input class="form-control" name="tagline" maxlength="100" value="{{ old('tagline',$workspace->brand?->tagline) }}"></label>
        @if($workspace->brand?->logo)<label><input type="checkbox" class="form-check-input" name="remove_logo" value="1"> Remove current logo</label>@endif
        <label class="col-12">Portal footer<textarea class="form-control" name="footer" maxlength="240" rows="2">{{ old('footer',$workspace->brand?->footer) }}</textarea></label>
        <label class="col-sm-6">Agency reference<input class="form-control" name="agency_reference" maxlength="80" value="{{ old('agency_reference',$workspace->agency_reference) }}" placeholder="Client ID or account manager"></label>
        <label class="col-sm-6">Monthly fee · {{ $workspace->currency }}<input class="form-control" name="agency_fee" inputmode="decimal" value="{{ old('agency_fee',$workspace->agency_fee && $workspace->fee_currency===$workspace->currency?App\Services\Ledger::format($workspace->agency_fee,$workspace->currency,false):'') }}"></label>
        <div class="small text-body-secondary">Enable recurring invoices separately under Agency revenue in the billing home. A changed fee requires agreement review. @if($workspace->agency_fee && $workspace->fee_currency!==$workspace->currency)Base currency changed. Re-enter the fee or save to clear it.@endif</div>
        <label class="col-12">Client domain · {{ $domain?'Active':($workspace->portal_domain?'Pending approval or subscription':'Default host') }}
            <input class="form-control" name="portal_domain" value="{{ old('portal_domain',$workspace->portal_domain) }}" placeholder="clients.example.com">
        </label>
        <div class="small text-body-secondary">Optional on Reseller and Enterprise. Requires operator approval, DNS and HTTPS. Changing the domain revokes all client links in this workspace.</div>
        <div><button class="btn btn-primary">Save settings</button></div>
    </form>
</section>
@else
<a href="{{ route('customers') }}">← Customers</a>
@endif
<section class="panel p-4 mb-4 text-break" id="links">
    <h2 class="h5">{{ __('Client portal') }} · {{ $scope }}</h2>
    <p>{{ $customer?'Share this customer’s invoice balances and receipts only.':'Share business totals by currency without customer names or invoice details.' }} Anyone with the private link can read it. Creating a replacement expires the previous link for this scope.</p>
    @if($url)
        <div class="alert alert-success">
            <label class="w-100">Copy this private link now<input readonly class="form-control my-2" value="{{ $url }}"></label>
            <a target="_blank" rel="noreferrer" href="{{ $url }}">Preview client portal ↗</a>
        </div>
    @endif
    <form method="post" class="d-flex gap-2 align-items-end flex-wrap mb-3" action="{{ route('agency.issue') }}">
        @csrf
        <input type="hidden" name="scope" value="{{ $customer?'customer':'business' }}">
        @if($customer)<input type="hidden" name="customer" value="{{ $customer->id }}">@endif
        <label>Valid for<select class="form-select" name="days">@foreach([1,7,14,30] as $days)<option value="{{ $days }}" @selected($days===7)>{{ $days }} {{ Str::plural('day',$days) }}</option>@endforeach</select></label>
        <button class="btn btn-primary">Create private link</button>
        @unless($customer)<a href="{{ route('customers') }}" class="btn border">Choose a customer</a>@endunless
    </form>
    <h3 class="h6 mt-4">Unexpired workspace links</h3>
    @forelse($links as $link)
        <div class="border-top py-2 d-flex flex-wrap align-items-center gap-2">
            <div class="me-auto"><strong>{{ $link->name??'Business totals' }}</strong><div class="small">{{ $link->host }} · Expires {{ $link->expires_at }} UTC</div></div>
            <form method="post" action="{{ route('agency.revoke',$link->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Revoke</button></form>
        </div>
    @empty<p class="text-body-secondary small">No unexpired links.</p>@endforelse
    {{ $links->withQueryString()->links('pager') }}
</section>
@if(!$customer && $portfolioRows->total()<$portfolio['limit'])
<section id="new-business" class="panel p-4 mb-4">
    <h2 class="h5">New business</h2>
    <p class="small text-body-secondary">Starts with an empty ledger, external AI disabled and explicit email consent required.</p>
    <form method="post" class="row g-3" action="{{ route('agency.create') }}">
        @csrf
        <label class="col-md-8">Business name<input class="form-control" name="name" value="{{ old('name') }}" maxlength="120" required></label>
        <label class="col-md-4">Base currency<select class="form-select" name="currency">@foreach(App\Services\Regional::CURRENCIES as $code)<option @selected($workspace->currency===$code)>{{ $code }}</option>@endforeach</select></label>
        <label class="col-md-6">Language<select class="form-select" name="locale">@foreach(App\Http\Controllers\WorkspaceController::LOCALES as $code=>$label)<option value="{{ $code }}" @selected($workspace->locale===$code)>{{ $label }}</option>@endforeach</select></label>
        <label class="col-md-6">Time zone<select class="form-select" name="timezone">@foreach(DateTimeZone::listIdentifiers() as $zone)<option @selected($workspace->timezone===$zone)>{{ $zone }}</option>@endforeach</select></label>
        <div><button class="btn btn-primary">Create and switch</button></div>
    </form>
</section>
@endif
@endsection
