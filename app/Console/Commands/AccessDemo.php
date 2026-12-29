<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\WorkspaceAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AccessDemo extends Command
{
    protected $signature = 'app:access-demo';

    protected $description = 'Populate an empty isolated role-testing database with fictional users';

    public function handle(): int
    {
        if (! $this->input->isInteractive() || ! app()->environment(['local', 'staging', 'testing']) || (! app()->runningUnitTests() && ! str_ends_with(DB::getDatabaseName(), '_access_demo')) || config('billing.admins') || User::query()->exists()) {
            $this->error('Use an empty isolated local or staging database ending in _access_demo, no configured admins, and an interactive terminal.');

            return self::FAILURE;
        }
        $passwords = [];
        foreach (['admin', 'owner', 'manager', 'agent', ...array_keys(WorkspaceAccess::PRESETS), 'reviewer'] as $role) {
            $password = $this->secret('Choose password for '.$role.'@example.test', false);
            if (! is_string($password) || strlen($password) < 14 || strlen($password) > 72 || in_array($password, $passwords, true)) {
                $this->error('Use a different password of 14 to 72 bytes for each demo account. No accounts created.');

                return self::FAILURE;
            }
            $passwords[$role] = $password;
        }
        DB::transaction(function () use ($passwords): void {
            $users = [];
            foreach ($passwords as $role => $password) {
                $user = User::create(['email' => $role.'@example.test', 'name' => 'Demo '.ucfirst($role), 'password' => $password]);
                $user->platform_admin = $role === 'admin';
                $user->save();
                $users[$role] = $user;
            }
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            $workspace = DB::table('workspaces')->insertGetId(['owner_id' => $users['owner']->id, 'name' => 'Access Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'] + $timestamps);
            $scope = ['workspace_id' => $workspace];
            $review = DB::table('workspace_roles')->insertGetId($scope + ['name' => 'Reviewer', 'permissions' => json_encode(['stock', 'receipts'], JSON_THROW_ON_ERROR)]);
            foreach ($users as $role => $user) {
                if (! in_array($role, ['admin', 'owner'], true)) {
                    DB::table('team_members')->insert($scope + ['role' => $role === 'reviewer' ? 'r'.$review : $role, 'user_id' => $user->id, 'email' => $user->email]);
                }
            }
            $customer = DB::table('workspace_customers')->insertGetId($scope + ['name' => 'Fictional buyer', 'email' => 'buyer@example.test'] + $timestamps);
            $invoice = DB::table('workspace_invoices')->insertGetId($scope + ['number' => 'ACCESS-01', 'customer_id' => $customer, 'description' => 'Sample order', 'currency' => 'USD', 'total' => 15000, 'issued_on' => today()->subDays(8), 'due_on' => today()->subDay()] + $timestamps);
            DB::table('workspace_payments')->insert(['invoice_id' => $invoice, 'amount' => 5000, 'reference' => 'ACCESS-PAY', 'paid_on' => today()] + $timestamps);
            DB::table('team_cases')->insert(['invoice_id' => $invoice, 'agent_id' => $users['agent']->id]);
            DB::table('inventory_items')->insert($scope + ['name' => 'Sample print', 'kind' => 'product', 'currency' => 'USD', 'sku' => 'PRINT', 'price' => 5000]);
            DB::table('support_tickets')->insert($scope + ['subject' => 'Sample import question', 'category' => 'other', 'priority' => 'normal', 'reply_due' => now()->addDay(), 'resolve_due' => now()->addDays(3)] + $timestamps);
        });
        $this->info('Fictional access accounts created. Use separate private browser sessions.');

        return self::SUCCESS;
    }
}
