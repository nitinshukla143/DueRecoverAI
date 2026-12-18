<?php

namespace App\Console\Commands;

use App\Jobs\DeliverReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('reminders:dispatch')]
#[Description('Queue due invoice follow-ups and flag interrupted delivery attempts')]
class DispatchReminders extends Command
{
    public function handle(): int
    {
        DB::table('workspace_communications')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'unknown', 'reason' => 'Interrupted. Verify with provider before resending.', 'updated_at' => now()]);
        DB::table('workspace_communications')->where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->select('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DeliverReminder::dispatch($row->id);
                }
            });

        return self::SUCCESS;
    }
}
