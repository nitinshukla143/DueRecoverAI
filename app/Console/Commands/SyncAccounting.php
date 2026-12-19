<?php

namespace App\Console\Commands;

use App\Services\AccountingClient;
use App\Services\AccountingSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('accounting:sync')]
#[Description('Pull one invoice page per configured accounting source')]
class SyncAccounting extends Command
{
    public function handle(AccountingSync $sync): int
    {
        $id = config('accounting.workspace');
        if (blank($id) || app()->environment('demo')) {
            return self::SUCCESS;
        }
        $workspace = DB::table('workspaces')->find($id);
        if (! $workspace) {
            return self::FAILURE;
        }
        $success = true;
        foreach (AccountingClient::PROVIDERS as $provider => $name) {
            if (AccountingClient::configured($workspace->id, $provider) && ! $sync->sync($workspace, $provider)) {
                $this->error("$name could not finish. Review Accounting.");
                $success = false;
            }
        }

        return $success ? self::SUCCESS : self::FAILURE;
    }
}
