<?php

namespace App\Jobs;

use App\Mail\RetentionNotice;
use App\Services\Retention;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendRetention implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $reference) {}

    public function handle(Retention $retention): void
    {
        $query = DB::table('retention_notices')->where('reference', $this->reference);
        $notice = (clone $query)->first();
        if (! $notice || ! (clone $query)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()])) {
            return;
        }
        $w = $retention->candidate($notice->workspace_id);
        if (! Retention::live() || $w?->occasion !== $notice->occasion || $notice->created_at < now()->subDay()->toDateTimeString()) {
            $query->update(['status' => 'skipped', 'updated_at' => now()]);

            return;
        }
        try {
            $result = Mail::to($w->email)->send(new RetentionNotice($w->name, $notice->campaign, $this->reference));
            $status = $result ? 'sent' : 'unknown';
        } catch (Throwable) {
            $status = 'unknown';
        }
        $query->update(['status' => $status, 'updated_at' => now()]);
    }
}
