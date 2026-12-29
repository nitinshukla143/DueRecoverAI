<h1>{{ $workspaceName }}</h1>
<p>{{ App\Services\Retention::Messages[$campaign] }}</p>
<p><a href="{{ route('retention.open',$reference) }}">Review billing for {{ $workspaceName }}</a></p>
<p>You opted into workspace billing and return offers. Sign in using the link above to turn off these emails in Billing. We will never ask for your card details by email.</p>
