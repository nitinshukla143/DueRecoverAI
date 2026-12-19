<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ChallengeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $demo = app()->environment('demo') && DB::getDriverName() === 'sqlite' && basename(DB::getDatabaseName()) === 'demo.sqlite' && getenv('DEMO_PASSWORD');
        if ((! app()->runningUnitTests() && ! $demo) || User::query()->exists()) {
            throw new RuntimeException('Use an empty isolated demo database.');
        }
        DB::transaction(function () use ($demo) {
            $user = User::create(['name' => 'Mira Patel', 'email' => 'mira@example.test', 'password' => $demo ? getenv('DEMO_PASSWORD') : Str::random(32)]);
            $timestamps = ['created_at' => now()->subMonths(6), 'updated_at' => now()];
            $workspace = DB::table('workspaces')->insertGetId(['owner_id' => $user->id, 'name' => 'Harbor Design Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'] + $timestamps);
            if ($demo) {
                $agent = User::create(['name' => 'Alex Lee', 'email' => 'alex@example.test', 'password' => Str::random(32)]);
                DB::table('team_members')->insert(['workspace_id' => $workspace, 'user_id' => $agent->id, 'email' => $agent->email, 'role' => 'agent']);
            }
            $customers = [];
            foreach (['Juniper Books', 'North Pier', 'Blue Peak', 'Cedar Labs'] as $i => $name) {
                $customers[] = DB::table('workspace_customers')->insertGetId(['workspace_id' => $workspace, 'name' => $name, 'email' => "accounts$i@example.test"] + $timestamps);
            }
            $schedule = [[3, -145], [3, -110], [3, -80], [0, -52], [0, -32], [1, -18], [2, -8], [3, 4], [0, 16]];
            foreach ($schedule as $i => [$customer, $days]) {
                $due = today()->addDays($days);
                $issued = $due->copy()->subDays(21);
                $total = 65000 + $i * 12500;
                $invoice = DB::table('workspace_invoices')->insertGetId(['workspace_id' => $workspace, 'customer_id' => $customers[$customer], 'number' => 'DR-'.(101 + $i), 'description' => 'Design services', 'issued_on' => $issued->toDateString(), 'due_on' => $due->toDateString(), 'currency' => 'USD', 'total' => $total, 'created_at' => $issued, 'updated_at' => now()]);
                if ($demo && in_array($i, [5, 6, 8], true)) {
                    DB::table('team_cases')->insert(['invoice_id' => $invoice, 'agent_id' => $agent->id, 'stage' => $i === 6 ? 'escalated' : 'open', 'review_by' => $i === 6 ? now()->addHours(18) : null]);
                    DB::table('team_events')->insert(['workspace_id' => $workspace, 'invoice_id' => $invoice, 'actor_id' => $user->id, 'action' => 'Assigned to '.$agent->email, 'created_at' => now()->subDay()]);
                    if ($i === 6) {
                        DB::table('team_events')->insert(['workspace_id' => $workspace, 'invoice_id' => $invoice, 'actor_id' => $agent->id, 'action' => 'Escalated', 'note' => 'Please verify the disputed design charge against the contract.', 'created_at' => now()->subHours(6)]);
                    }
                }
                if ($i <= 4) {
                    DB::table('workspace_payments')->insert(['invoice_id' => $invoice, 'amount' => $i === 4 ? 40000 : $total, 'paid_on' => $due->copy()->addDays($i * 2)->toDateString(), 'reference' => 'Receipt-'.($i + 1), 'created_at' => $due, 'updated_at' => now()]);
                }
                if ($i === 5 || $i === 6) {
                    $dispute = $i === 6;
                    $entry = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $invoice, 'kind' => 'reply', 'state' => 'confirmed', 'balance' => $total, 'disputed' => $dispute, 'amount' => $dispute ? null : $total, 'promised_on' => $dispute ? null : today()->addDays(3)->toDateString(), 'body' => $dispute ? 'Please review the duplicate design charge.' : 'We will pay the balance in three days.', 'received_on' => today()->toDateString(), 'source' => 'Demo', 'created_at' => now(), 'updated_at' => now()]);
                    if ($demo) {
                        $phone = '+12025550123';
                        if ($dispute) {
                            DB::table('workspace_customers')->where('id', $customers[2])->update(['phone' => $phone]);
                        }
                        DB::table('workspace_inbox')->insert([
                            'workspace_id' => $workspace, 'invoice_id' => $invoice, 'recovery_id' => $entry, 'event_key' => hash('sha256', 'demo-'.$invoice),
                            'channel' => $dispute ? 'whatsapp' : 'email', 'sender' => $dispute ? $phone : 'accounts1@example.test',
                            'subject' => $dispute ? null : 'Re: Invoice DR-106', 'body' => $dispute ? 'Please review the duplicate design charge.' : 'We will pay the balance in three days.',
                            'category' => $dispute ? 'dispute' : 'promise', 'source' => 'Demo', 'match_reason' => 'Invoice number', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }
}
