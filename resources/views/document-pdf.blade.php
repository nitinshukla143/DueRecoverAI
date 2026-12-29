<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
body{font:11pt "DejaVu Sans",sans-serif;color:#192542;line-height:1.5}
h1,h2{color:#4437c6}p,div,h1{overflow-wrap:break-word}
section{page-break-inside:avoid;border-top:1px solid #aaa;margin-top:24px}
small{font-size:8pt}
</style></head><body>
<p>AGREEMENT · VERSION {{ $agreement->revision }}</p>
<h1>{{ $agreement->title }}</h1>
<p>{{ $agreement->business }} · {{ $agreement->customer }}</p>
@if($agreement->invoice)<p>Invoice {{ $agreement->invoice }}</p>@endif
@if($agreement->renewal)<p>Renewal {{ $agreement->renewal }}</p>@endif
<div style="white-space:pre-wrap">{{ $agreement->terms }}</div>
<section>
@if($signature)
    <h2>Electronic acceptance</h2>
    <p>{{ $signature->consent }}</p>
    <p>{{ $signature->signer }} · {{ $signature->email }}<br>{{ $signature->time }}</p>
@else
    <h2>Awaiting signature</h2>
@endif
<small>Agreement record SHA-256<br>{{ $version->digest }}</small>
</section></body></html>
