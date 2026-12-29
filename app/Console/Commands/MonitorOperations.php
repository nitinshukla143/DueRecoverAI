<?php

namespace App\Console\Commands;

use App\Jobs\WorkerHeartbeat;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('app:monitor-operations')]
class MonitorOperations extends Command
{
    protected $description = 'Check scheduler, worker and backup freshness and log degraded operations';

    public static function checks(): array
    {
        $limit = now()->subMinutes(15)->timestamp;
        $checks = [
            'Scheduler' => cache('operations:reminders', 0) > $limit,
            'No failed jobs' => ! DB::table('failed_jobs')->exists(),
            'Report queue current' => ! DB::table('analytics_exports')->whereIn('status', ['queued', 'building'])->where('created_at', '<', now()->subMinutes(15))->exists(),
        ];
        foreach (WorkerHeartbeat::lanes() as $lane) {
            $checks['Worker '.$lane] = ! in_array(config('queue.default'), ['sync', 'null'], true) && cache('operations:worker:'.$lane, 0) > $limit;
        }
        if (config('operations.backups.enabled')) {
            $checks['Database backup'] = cache('operations:backup', 0) > now()->subHours(26)->timestamp;
        }

        return $checks;
    }

    public function handle(): int
    {
        $failed = [];
        foreach (self::checks() as $label => $ok) {
            $this->line($label.($ok ? ' OK' : ' needs attention'));
            if (! $ok) {
                $failed[] = $label;
            }
        }
        if ($failed) {
            Log::warning('Operations check failed', ['checks' => $failed]);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
