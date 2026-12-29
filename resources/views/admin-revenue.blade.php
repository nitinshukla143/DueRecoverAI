<section aria-labelledby="retention-heading" class="mb-4">
    <h2 id="retention-heading" class="h4">Revenue and retention</h2>
    <p class="small text-body-secondary">Current catalog prices · direct subscriptions only · excludes one-time packs and invoice receipts</p>
    <div class="row g-3">
        @foreach($retention['currencies'] as $code=>$totals)
            <div class="col-lg-6">
                <article class="panel p-4 h-100">
                    <h3 class="h6">{{ $code }} · {{ $code==='USD'?'Stripe':'Razorpay' }}</h3>
                    <p class="mb-1">Monthly recurring revenue (MRR)</p>
                    <strong class="fs-3">{{ $code }} {{ App\Services\Ledger::format($totals['mrr'],$code) }}</strong>
                    <dl class="mt-3 mb-0">
                        @foreach(['arr'=>'Annual run rate (ARR)','renewals'=>'Renewals due in 30 days','exposed'=>'Monthly value at risk in 30 days','ltv'=>'Average lifetime revenue to date'] as $field=>$label)
                            <div class="d-flex flex-wrap justify-content-between gap-2 py-2 border-top">
                                <dt class="fw-normal">{{ $label }}</dt>
                                <dd class="fw-semibold mb-0">{{ $totals[$field]===null?'No payments':$code.' '.App\Services\Ledger::format($totals[$field],$code) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if(array_key_exists('forecast',$totals))
                        <div class="border-top pt-3">
                            <h4 class="h6">30-day MRR forecast</h4>
                            <strong>{{ $totals['forecast']===null?'Insufficient history':$code.' '.App\Services\Ledger::format($totals['forecast'],$code) }}</strong>
                            <p class="small my-2">No renewals · {{ $code }} {{ App\Services\Ledger::format($totals['floor'],$code) }}<br>
                            All renew · {{ $code }} {{ App\Services\Ledger::format($totals['scheduled'],$code) }}</p>
                            <details class="small mb-2"><summary>How the estimate works</summary>
                                Existing subscriptions only. Scheduled changes apply at renewal. Stopping plans are excluded and unconfirmed changes keep current pricing. For renewals due, we estimate losses from the last 30 days by provider and subscription age (under 30 days or older). Each group needs ten opening workspaces. Group risk is an estimate, not an individual prediction or cash receipt.
                            </details>
                        </div>
                    @endif
                    <small class="text-body-secondary">Lifetime average across {{ $totals['customers'] }} paying workspaces, before fees or refunds.</small>
                </article>
            </div>
        @endforeach
        @foreach([['Estimated 30-day workspace churn','lost','opening','lost from the opening paid cohort'],['Trial conversion','converted','trials','paid during a completed 14-day trial']] as [$title,$part,$base,$description])
            <div class="col-md-6">
                <article class="panel p-4 h-100">
                    <h3 class="h6">{{ $title }}</h3>
                    @if($retention[$base])
                        @php($percent=round(100*$retention[$part]/$retention[$base],1))
                        <strong class="fs-3">{{ $percent }}%</strong>
                        <p class="small mb-2">{{ $retention[$part] }} of {{ $retention[$base] }} {{ $description }}</p>
                        <div class="progress" role="progressbar" aria-label="{{ $title }}" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" style="height:8px">
                            <div class="progress-bar {{ $part==='lost'?'bg-warning':'bg-success' }}" style="width:{{ $percent }}%"></div>
                        </div>
                    @else
                        <p class="mb-0">No eligible cohort yet.</p>
                    @endif
                </article>
            </div>
        @endforeach
    </div>
    <details class="panel p-4 mt-3">
        <summary class="fw-semibold">Six-month retention by first payment</summary>
        <p class="small text-body-secondary mt-2">Paid access today includes reactivated workspaces. Newer cohorts have had less time to churn.</p>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>First paid (UTC)</th><th>Joined</th><th>Still paid</th><th>Retention</th></tr></thead>
            <tbody>
            @foreach($retention['cohorts'] as $month=>$cohort)
                <tr><th>{{ $month }}</th><td>{{ $cohort['joined'] }}</td><td>{{ $cohort['retained'] }}</td>
                <td>{{ $cohort['joined']?round(100*$cohort['retained']/$cohort['joined'],1).'%':'—' }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </details>
    <article class="panel p-4 mt-3">
        <h3 class="h5">Renewal outlook</h3>
        <p class="small text-body-secondary">Next 30 days and recent failed renewals. Provider checks come first. These signals are estimates and trigger no customer contact.</p>
        @if($retention['watchCount'])
            <div class="table-responsive"><table class="table align-middle">
                <thead><tr><th>Workspace</th><th>Paid through (UTC)</th><th>Lifetime gross</th><th>Next charge</th><th>Suggested action</th></tr></thead>
                <tbody>
                    @foreach($retention['upcoming'] as $item)
                        <tr>
                            <td>#{{ $item['workspace'] }} {{ $item['name'] }}<small class="d-block">{{ ucfirst($item['plan']) }}</small></td>
                            <td>{{ $item['until'] }}</td>
                            <td>
                                @forelse(($item['lifetime'] ?? []) as $currency=>$gross)
                                    <span class="d-block">{{ $currency }} {{ App\Services\Ledger::format((int)$gross,$currency) }}</span>
                                @empty — @endforelse
                            </td>
                            <td>{{ $item['amount']===null?'—':$item['currency'].' '.App\Services\Ledger::format($item['amount'],$item['currency']) }}</td>
                            <td>{{ $item['reason'] }}
                                @if(isset($item['risk']))<small class="d-block">Group churn estimate · {{ number_format($item['risk']*100,1) }}%</small>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <small>Showing {{ count($retention['upcoming']) }} of {{ $retention['watchCount'] }} subscriptions.</small>
        @else
            <p>No renewals to review.</p>
        @endif
        <details class="mt-3 small">
            <summary>How these estimates work</summary>
            <p class="mt-2">MRR uses monthly equivalents for renewing subscriptions. ARR is twelve times MRR. Scheduled changes affect the next charge. Ending plans and unconfirmed changes are excluded from expected charges. At-risk value includes failed payments, uncertain changes and planned exits due within 30 days.</p>
            <p>Churn compares reconstructed opening coverage to paid access today. Past gaps may be missing. Conversion counts first payments in the primary workspace during completed trials. Lifetime revenue averages recorded subscription payments per paying workspace in each currency.</p>
        </details>
    </article>
</section>
