<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>{{ $workspace->brand_name??$workspace->name }} · {{ __('Client portal') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body>
@php($name=$workspace->brand_name??$workspace->name)
<main class="container py-5 text-break" style="max-width:960px">
    <header class="d-flex align-items-center gap-3 mb-5">
        @include('brand-mark')
        <div class="me-auto"><strong class="fs-4">{{ $name }}</strong><div class="small">{{ $workspace->brand?->tagline }}</div></div>
        <span class="badge text-bg-light">{{ __('Client portal') }}</span>
    </header>
    <div class="eyebrow mb-2">{{ App\Services\Regional::date($today) }} · {{ $workspace->timezone }}</div>
    <h1>{{ $customer?->name??$workspace->name }}</h1>
    @forelse($totals as $row)
        <section class="panel p-4 my-4" style="border-top:5px solid {{ $workspace->brand_color }}">
            <h2 class="h5">{{ $row->currency }}</h2>
            <div class="row g-3">
                @foreach(['Outstanding'=>'outstanding','Overdue'=>'overdue','Verified receipts'=>'received'] as $label=>$key)
                    <div class="col-sm-4"><div class="text-body-secondary">{{ __($label) }}</div><strong class="fs-3">{{ App\Services\Regional::money($row->$key,$row->currency) }}</strong></div>
                @endforeach
            </div>
        </section>
    @empty<p class="panel p-4 my-4">No invoices yet.</p>@endforelse
    @if($invoices)
        <section class="panel p-4 mb-4">
            <h2 class="h5">{{ __('Invoices') }}</h2>
            @foreach($invoices as $invoice)
                <div class="row gy-2 py-3 border-top">
                    <div class="col-sm-4"><strong>{{ $invoice->number }}</strong><div class="small">{{ __('Due') }} {{ App\Services\Regional::date($invoice->due_on) }}</div></div>
                    @foreach(['Received'=>'paid','Balance due'=>'balance'] as $label=>$key)
                        <div class="col-sm-4"><div class="small text-body-secondary">{{ __($label) }}</div><strong>{{ $invoice->currency }} {{ App\Services\Regional::money($invoice->$key,$invoice->currency) }}</strong></div>
                    @endforeach
                </div>
            @endforeach
            {{ $invoices->links('pagination::simple-bootstrap-5') }}
        </section>
    @endif
    @if($workspace->brand_email)<a href="mailto:{{ $workspace->brand_email }}">{{ $workspace->brand_email }}</a>@endif
    <footer class="small text-body-secondary mt-3">{{ $workspace->brand?->footer }}</footer>
</main>
</body>
</html>
