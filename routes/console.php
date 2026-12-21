<?php

use App\Jobs\PlaceVoiceCall;
use App\Jobs\SyncBankFeed;
use App\Services\FinanceMonitor;
use App\Services\GlobalBank;
use App\Services\PaymentReview;
use App\Services\PlanAlerts;
use App\Services\StatementReconciliation;
use App\Services\TrueLayer;
use App\Services\VirtualCfo;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reminders:dispatch')->everyMinute()->withoutOverlapping(5);
Schedule::command('workflows:run')->everyFifteenMinutes()->withoutOverlapping(30);
Schedule::command('accounting:sync')->everyThirtyMinutes()->withoutOverlapping(30);

Schedule::call(function (): void {
    $calls = DB::table('voice_calls');
    (clone $calls)->whereIn('state', ['dialing', 'listening'])->where('updated_at', '<', now()->subMinutes(10))->update(['state' => 'escalated', 'reason' => 'Provider outcome unknown. Check before calling again.', 'updated_at' => now()]);
    foreach ($calls->where('state', 'scheduled')->where('scheduled_at', '<=', now('UTC'))->orderBy('scheduled_at')->limit(100)->pluck('id') as $id) {
        PlaceVoiceCall::dispatch($id);
    }
})->name('voice:dispatch')->everyMinute()->withoutOverlapping(5);
Schedule::command('agency:rebill')->hourly()->withoutOverlapping(30);
Schedule::command('agency:collect')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('agency:collect --reconcile')->everyFifteenMinutes()->withoutOverlapping(30);

Artisan::command('payments:reconcile', function (PaymentReview $review): int {
    $failed = false;
    $payments = $review->receipts((int) config('collections.workspace_id'))->whereIn('p.id', DB::table('payment_cases')->where('open', true)->whereIn('kind', ['refund', 'dispute'])->select('payment_id'));
    foreach ($payments->lazyById(50, 'p.id', 'id') as $payment) {
        try {
            $review->sync($payment);
        } catch (Throwable $error) {
            $this->warn('Check payment '.$payment->id);
            $failed = true;
        }
    }

    return $failed ? 1 : 0;
})->purpose('Refresh unresolved Stripe refunds and disputes');
Schedule::command('payments:reconcile')->hourly()->withoutOverlapping(90);

Artisan::command('bank:reconcile', function (StatementReconciliation $bank): int {
    $count = 0;
    $failed = false;
    foreach (DB::table('bank_entries')->distinct()->orderBy('workspace_id')->pluck('workspace_id') as $workspace) {
        try {
            $count += $bank->match($workspace);
        } catch (Throwable $error) {
            $failed = true;
            $this->warn('Review bank settlements for workspace '.$workspace);
        }
    }
    $this->info($count.' new settlements.');

    return $failed ? 1 : 0;
})->purpose('Match outstanding bank transactions and flag changed settlements');
Schedule::command('bank:reconcile')->hourlyAt(20)->withoutOverlapping(90);

Artisan::command('bank:sync', function (TrueLayer $provider): void {
    if (! $provider->mode()) {
        return;
    }
    $feeds = DB::table('bank_feeds')->where('mode', $provider->mode())->whereNotNull('credentials')
        ->where(function (Builder $query): void {
            $query->whereNull('requested_at')->orWhere('requested_at', '<=', now()->subHours(6))->orWhereNotNull('task');
        });
    foreach ($feeds->select('id', 'task')->lazyById(100) as $feed) {
        SyncBankFeed::dispatch($feed->id, $feed->task);
    }
})->purpose('Queue due bank feeds and recover missed completion callbacks');
Schedule::command('bank:sync')->everyFiveMinutes()->withoutOverlapping(10);

Artisan::command('bank:global', function (GlobalBank $bank): int {
    $failed = false;
    foreach (DB::table('bank_sources')->whereIn('provider', ['plaid', 'gocardless'])->where('state', '<>', 'paused')->lazyById(100) as $source) {
        $bank->sync($source->id);
        if (DB::table('bank_sources')->where('id', $source->id)->value('state') === 'attention') {
            $this->warn('Review source '.$source->id);
            $failed = true;
        }
    }

    return $failed ? 1 : 0;
})->purpose('Refresh authorized Plaid and GoCardless accounts');
Schedule::command('bank:global')->dailyAt('03:15')->withoutOverlapping(120);

Artisan::command('plans:notify', function (PlanAlerts $alerts): void {
    $this->info($alerts->queueDue().' financial alerts queued.');
})->purpose('Queue opted-in owner cash plan digests');
Schedule::command('plans:notify')->everyFiveMinutes()->withoutOverlapping(15);

Artisan::command('cfo:reports', function (VirtualCfo $cfo): int {
    $failed = false;
    foreach (DB::table('cfo_schedules')->whereIn('frequency', ['weekly', 'monthly'])->lazyById(100) as $schedule) {
        try {
            $workspace = DB::table('workspaces')->where('owner_id', $schedule->owner_id)->find($schedule->workspace_id);
            if (! $workspace) {
                continue;
            }
            $local = now($workspace->timezone);
            if ($local->hour < $schedule->hour || ($schedule->frequency === 'weekly' ? ! $local->isMonday() : $local->day !== 1)) {
                continue;
            }
            $cfo->generate($workspace, $schedule->currency, $local->toDateString(), $schedule->frequency);
        } catch (Throwable) {
            $failed = true;
            $this->warn('Review CFO schedule '.$schedule->id);
        }
    }

    return $failed ? 1 : 0;
})->purpose('Create due in-app executive report snapshots');
Schedule::command('cfo:reports')->everyFifteenMinutes()->withoutOverlapping(30);

Artisan::command('finance:monitor', function (FinanceMonitor $assistant): int {
    $failed = false;
    foreach (['email', 'whatsapp'] as $channel) {
        DB::table('finance_reviews')->where($channel, 'sending')->where('updated_at', '<', now()->subMinutes(15))->update([$channel => 'unknown']);
        DB::table('finance_reviews')->where($channel, 'queued')->where('created_at', '<', now()->subDay())->update([$channel => 'cancelled']);
    }
    foreach (DB::table('finance_monitors')->where('enabled', true)->lazyById(100) as $monitor) {
        try {
            $assistant->run($monitor);
        } catch (Throwable) {
            $failed = true;
            $this->warn('Review finance monitor '.$monitor->id);
        }
    }

    return $failed ? 1 : 0;
})->purpose('Run daily owner finance reviews');
Schedule::command('finance:monitor')->everyFifteenMinutes()->withoutOverlapping(30);
