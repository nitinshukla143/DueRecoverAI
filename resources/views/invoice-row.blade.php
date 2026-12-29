<a class="invoice-link bill-row" href="{{ route('invoices.show',$invoice->id) }}">
    <div class="bill-person">
        <span aria-hidden="true">{{ Str::upper(Str::substr($invoice->customer,0,1)) }}</span>
        <div class="text-break"><strong>{{ $invoice->customer }}</strong><small>{{ $invoice->number }}</small></div>
    </div>
    <span class="bill-date"><span class="d-md-none">{{ __('Due') }} </span>{{ App\Services\Regional::date($invoice->due_on) }}</span>
    <div class="bill-tags">
        @if(!$invoice->balance)
            <span class="badge text-bg-success">{{ __('Paid') }}</span>
        @else
            @if($invoice->due_on < $today)<span class="badge text-bg-danger">{{ __('Overdue') }}</span>@endif
            @if($invoice->paid || $invoice->due_on >= $today)<span class="badge text-bg-light">{{ __($invoice->paid ? 'Partially paid' : 'Unpaid') }}</span>@endif
        @endif
    </div>
    <strong class="amount">{{ $invoice->currency }} {{ App\Services\Regional::money($invoice->balance,$invoice->currency) }} <span class="visually-hidden">{{ __('due') }}</span></strong>
</a>
