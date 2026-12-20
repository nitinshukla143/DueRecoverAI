<?php

namespace App\Jobs;

use App\Services\TrueLayer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncBankFeed implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 180;

    public function __construct(public int $feed, public ?string $task = null) {}

    public function uniqueId(): string
    {
        return $this->feed.':'.($this->task ?? 'request');
    }

    public function handle(TrueLayer $provider): void
    {
        $provider->sync($this->feed, true, $this->task);
    }
}
