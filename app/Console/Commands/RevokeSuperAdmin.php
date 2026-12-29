<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RevokeSuperAdmin extends Command
{
    protected $signature = 'app:revoke-super-admin {email}';

    protected $description = 'Remove a database administrator grant and end active sessions';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! $this->input->isInteractive() || ! $this->confirm('Remove this administrator grant and revoke all their sessions?')) {
            return self::FAILURE;
        }

        return DB::transaction(function () use ($email): int {
            $user = User::where('email', $email)->lockForUpdate()->first();
            if (! $user?->platform_admin || in_array((string) $user->id, config('billing.admins'), true)) {
                $this->error('No removable database grant. Check SUPER_ADMIN_IDS and refresh configuration first.');

                return self::FAILURE;
            }
            $user->platform_admin = false;
            $user->security_version++;
            $user->remember_token = null;
            $user->save();
            DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('account_events')->insert(['user_id' => $user->id, 'event' => 'Administrator revoked', 'address' => 'console', 'agent' => 'Artisan', 'flagged' => true, 'created_at' => now()]);
            $this->info('Administrator access removed. Standard account retained.');

            return self::SUCCESS;
        });
    }
}
