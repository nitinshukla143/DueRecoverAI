<a class="invoice-link d-flex align-items-center flex-wrap gap-3 py-3 border-top text-reset text-decoration-none" href="{{ route('invoices.show',$invoice->id) }}">
    <div class="me-auto text-break">
        <strong class="text-primary-emphasis">{{ $invoice->number }} · {{ $invoice->customer }}</strong>
        <div class="small text-body-secondary">{{ __('Due') }} {{ App\Services\Regional::date($invoice->due_on) }}</div>
    </div>
    @if(!$invoice->balance)
        <span class="badge text-bg-success">{{ __('Paid') }}</span>
    @else
        @if($invoice->due_on < $today)<span class="badge text-bg-danger">{{ __('Overdue') }}</span>@endif
        <span class="badge text-bg-light">{{ __($invoice->paid ? 'Partially paid' : 'Unpaid') }}</span>
    @endif
    <strong class="amount">{{ $invoice->currency }} {{ App\Services\Regional::money($invoice->balance,$invoice->currency) }} {{ __('due') }} →</strong>
</a>
