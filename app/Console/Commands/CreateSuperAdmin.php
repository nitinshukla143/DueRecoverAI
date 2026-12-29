<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateSuperAdmin extends Command
{
    protected $signature = 'app:create-super-admin {email} {--name=Platform Administrator}';

    protected $description = 'Create a new platform administrator with a hidden password prompt';

    public function handle(): int
    {
        $data = ['email' => strtolower(trim($this->argument('email'))), 'name' => $this->option('name')];
        if (! $this->input->isInteractive() || Validator::make($data, ['email' => 'required|email:filter|max:255|unique:users,email', 'name' => 'required|string|max:100'])->fails()) {
            $this->error('Use an interactive terminal, a new valid email and a name. Existing accounts are never promoted.');

            return self::FAILURE;
        }
        $password = $this->secret('New administrator password', false);
        if (! is_string($password) || strlen($password) < 14 || strlen($password) > 72 || ! hash_equals($password, (string) $this->secret('Confirm password', false))) {
            $this->error('Enter matching passwords of 14 to 72 bytes.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($data, $password): void {
            $user = User::create($data + ['password' => $password]);
            $user->platform_admin = true;
            $user->save();
            DB::table('account_events')->insert(['user_id' => $user->id, 'event' => 'Administrator created', 'address' => 'console', 'agent' => 'Artisan', 'flagged' => true, 'created_at' => now()]);
        });
        $this->info('Administrator created. Sign in at /login and enable two-factor authentication.');

        return self::SUCCESS;
    }
}
