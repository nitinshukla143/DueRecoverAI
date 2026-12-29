<section class="panel p-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Autonomous finance assistant</h2>
        <span class="badge text-bg-{{ $monitor?->enabled?'success':'secondary' }}">{{ $monitor?->enabled?'Monitoring daily':'Off' }}</span>
    </div>
    <p class="small">Review {{ $currency }} sales, spending, runway and overdue tasks. Proposals require your approval. No money moves or customer messages.</p>
    <form method="post" action="{{ $url }}" class="border-top py-3">@csrf
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <label><input name="enabled" type="checkbox" value="1" @checked($monitor?->enabled)> Daily review</label>
            <label class="small d-flex gap-2 align-items-center"><select class="form-select form-select-sm w-auto" name="hour" aria-label="Review hour">
                @for($i=0;$i<24;$i++)<option value="{{ $i }}" @selected(($monitor?->hour??9)===$i)>{{ sprintf('%02d:00',$i) }}</option>@endfor
            </select>{{ $workspace->timezone }}</label>
            <button name="action" value="monitor" class="btn btn-sm btn-primary ms-auto">Save monitoring</button>
        </div>
        <div class="small mt-3">Send me a daily summary of anomaly and overdue task counts</div>
        @foreach($channels as $channel=>$mode)
            <label class="me-3 small"><input type="checkbox" name="{{ $channel }}" value="1" @checked($mode['active'])> {{ $channel==='email'?'Email':'WhatsApp' }} · {{ $mode['live']?'live':'simulation' }}</label>
            @if($monitor?->$channel && !$mode['active'])<span class="small text-danger">Destination or mode changed. Select again to confirm.</span>@endif
        @endforeach
    </form>
    @forelse($reviews ?? [] as $review)
        <details class="border-top py-2" @if($loop->first) open @endif>
            <summary>{{ $review->local_day }} · {{ count($review->data['signals']) }} flags · {{ $review->decision==='pending' && $review->local_day!==$today?'expired':$review->decision }}</summary>
            <p class="small mt-2">Runway · {{ $review->data['runway'] }} / Overdue actions · {{ $review->data['overdue'] }} / Comparable metrics · {{ $review->data['baselines'] }} of 2</p>
            @foreach($review->data['signals'] as $signal)<p class="alert alert-warning py-2">{{ $signal }}</p>@endforeach
            <p class="small">Last seven complete days vs four prior weeks. Flags sales drops or spending increases of at least 30%. Each prior week needs positive activity.</p>
            <strong class="text-break">{{ $review->data['proposal'] }}</strong>
            @if($review->decision==='pending' && $today===$review->local_day)
                <form class="my-2" method="post" action="{{ $url }}">@csrf
                    <input type="hidden" name="review" value="{{ $review->id }}">
                    <button name="action" value="approve" class="btn btn-sm btn-primary">Approve task for today</button>
                    <button name="action" value="dismiss" class="btn btn-sm border">Dismiss</button>
                </form>
            @endif
            <div class="small mt-2">Email · {{ $review->email }} / WhatsApp · {{ $review->whatsapp }}</div>
        </details>
    @empty<p class="small mb-0">The first review will appear after the scheduled check.</p>@endforelse
    {{ $reviews?->withQueryString()->links('pager') }}
</section>
