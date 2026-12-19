@php($planMoney=fn($value)=>$invoice->currency.' '.App\Services\Ledger::format($value,$invoice->currency))
<div class="d-flex align-items-center flex-wrap gap-2 mb-2">
    <strong class="me-auto">{{ $plan->parts }} {{ Str::plural('installment',$plan->parts) }} · {{ App\Services\PaymentPlans::CADENCES[$plan->cadence] }}</strong>
    <span class="badge text-bg-primary">{{ ucfirst($plan->state) }}</span>
</div>
<div class="mb-3">Plan total <strong>{{ $planMoney($plan->balance-$plan->credit) }}</strong>
    @if($plan->credit) · {{ $plan->discount }}% settlement credit of {{ $planMoney($plan->credit) }} @endif
</div>
@foreach($timeline as $row)
    <div class="d-flex flex-wrap align-items-center gap-2 py-2 border-top">
        <span class="me-auto">{{ $row['due'] }}</span>
        <strong>{{ $planMoney($row['amount']) }}</strong>
        @if($row['remaining'] && $row['remaining']<$row['amount'])<small>{{ $planMoney($row['remaining']) }} left</small>@endif
        <span class="badge {{ match($row['status']){'Missed'=>'text-bg-danger','Paid'=>'text-bg-success',default=>'text-bg-secondary'} }}">{{ $row['status'] }}</span>
    </div>
@endforeach
