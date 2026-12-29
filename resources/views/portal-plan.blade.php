<section class="panel p-4 mb-3">
    <h2 class="h5">Payment plan</h2>
    @if($plan)
        @include('installments')
        @if($plan->state==='offered' && auth()->id()===$workspace->owner_id)
            <p>Owner preview. Share the portal link privately for customer acceptance.</p>
        @elseif($plan->state==='offered' && $plan->first_due<$today)
            <p>The offer has expired. Please request new terms.</p>
        @elseif($plan->state==='offered')
            <p class="mt-3">Accept by {{ $plan->first_due }} ({{ $workspace->timezone }}). Acceptance applies any credit immediately. You pay each installment manually. No automatic charges.</p>
            <form method="post" class="d-flex gap-2 flex-wrap" action="{{ route($prefix.'plan',$token) }}" data-confirm="Confirm your response to this payment schedule?">
                @csrf<input type="hidden" name="previous" value="{{ $plan->id }}">
                <button class="btn btn-primary" name="action" value="accept">Accept plan</button>
                <button class="btn border" name="action" value="decline">Decline</button>
            </form>
        @elseif($plan->state==='requested')
            <p class="mt-3 mb-0">Awaiting review. Your original balance remains due.</p>
        @endif
    @endif
    @if(auth()->id()!==$workspace->owner_id && (!$plan || $plan->state==='offered'))
        <details class="mt-2">
            <summary>{{ $plan?'Request different terms':'Request installments' }}</summary>
            <form method="post" class="row g-3 mt-1" action="{{ route($prefix.'plan',$token) }}">
                @csrf<input type="hidden" name="previous" value="{{ $plan?->id??0 }}">
                <label class="col-sm-4">Payments<input name="parts" type="number" class="form-control" required min="1" max="{{ $workspace->plan_limit }}" value="{{ min(3,$workspace->plan_limit) }}"></label>
                <label class="col-sm-4">Frequency<select name="cadence" class="form-select">
                    @foreach(App\Services\PaymentPlans::CADENCES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select></label>
                <label class="col-sm-4">First due<input name="first_due" type="date" class="form-control" min="{{ $today }}" value="{{ now($workspace->timezone)->addWeek()->toDateString() }}" required></label>
                <small>Request the full balance over up to {{ $workspace->plan_limit }} payments within {{ $workspace->term_limit }} days. This replaces any open offer and requires approval.</small>
                <div><button class="btn border" name="action" value="request">Submit request</button></div>
            </form>
        </details>
    @endif
</section>
