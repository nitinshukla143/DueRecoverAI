<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class WorkerHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $lane, public int $sent)
    {
        $this->onQueue($lane);
    }

    public static function lanes(): array
    {
        $primary = config('queue.connections.'.config('queue.default').'.queue', 'default');

        return config('operations.priority') ? array_unique(['urgent', $primary, 'reports']) : [$primary];
    }

    public function handle(): void
    {
        cache()->put('operations:worker:'.$this->lane, $this->sent, 3600);
    }
}
