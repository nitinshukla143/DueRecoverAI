<?php

use App\Jobs\PlaceVoiceCall;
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
