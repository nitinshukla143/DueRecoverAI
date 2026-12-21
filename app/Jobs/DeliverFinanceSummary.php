<?php

namespace App\Jobs;

use App\Services\FinanceMonitor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverFinanceSummary implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $review, public string $channel) {}

    public function handle(FinanceMonitor $monitor): void
    {
        $monitor->deliver($this->review, $this->channel);
    }
}
