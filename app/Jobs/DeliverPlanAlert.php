<?php

namespace App\Jobs;

use App\Services\PlanAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverPlanAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $notification) {}

    public function handle(PlanAlerts $alerts): void
    {
        $alerts->deliver($this->notification);
    }
}
