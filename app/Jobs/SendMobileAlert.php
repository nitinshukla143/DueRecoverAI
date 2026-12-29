<?php

namespace App\Jobs;

use App\Services\MobileAlerts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SendMobileAlert implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 180;

    public function __construct(public int $workspace) {}

    public function uniqueId(): string
    {
        return (string) $this->workspace;
    }

    public function handle(MobileAlerts $alerts): void
    {
        if (! MobileAlerts::enabled()) {
            return;
        }
        $devices = MobileAlerts::active()->where('m.workspace_id', $this->workspace)->select('m.*', 'w.timezone')->get();
        if ($devices->isEmpty()) {
            return;
        }
        $counts = MobileAlerts::counts($this->workspace, $devices->first()->timezone);
        foreach ($devices as $device) {
            $paid = $counts['last_receipt'] > $device->last_receipt;
            $late = $counts['late'] > $device->late;
            if (! $paid && $counts['late'] === $device->late) {
                continue;
            }
            $row = DB::table('mobile_subscriptions')->where('id', $device->id)->where('subscription', $device->subscription);
            if (! MobileAlerts::active()->where('m.id', $device->id)->where('m.subscription', $device->subscription)->exists()) {
                continue;
            }
            $status = 200;
            if ($paid || $late) {
                try {
                    $status = $alerts->send(json_decode(Crypt::decryptString($device->subscription), true, flags: JSON_THROW_ON_ERROR), $paid, $late);
                } catch (\Throwable) {
                    $status = 503;
                }
            }
            if ($status === 410) {
                $row->delete();
            } elseif ($status === 200) {
                $row->update(['last_receipt' => max($counts['last_receipt'], $device->last_receipt), 'late' => $counts['late'], 'updated_at' => now()]);
            } else {
                logger()->warning('Mobile alert unavailable', ['device' => $device->id]);
            }
        }
    }
}
