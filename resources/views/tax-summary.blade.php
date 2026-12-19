@if($invoice->tax_type!=='none')
    <div class="my-3 text-break">
        <div>{{ __('Net amount') }} · {{ $money($invoice->total-$invoice->tax_amount) }}</div>
        <div>{{ $invoice->tax_type }} {{ $invoice->tax_basis/100 }}% · {{ $money($invoice->tax_amount) }}</div>
        @if($invoice->tax_id)<div>{{ __('Tax registration') }} · {{ $invoice->tax_id }}</div>@endif
        <strong>{{ __('Invoice total') }} · {{ $money($invoice->total) }}</strong>
    </div>
@endif
