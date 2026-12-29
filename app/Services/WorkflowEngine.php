<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkflowEngine
{
    public const SIGNALS = ['overdue' => 'Overdue balance', 'dispute' => 'Unresolved dispute', 'missed' => 'Missed payment promise', 'partial' => 'Overdue partial payment'];

    public const EFFECTS = ['assign' => 'Assign agent', 'escalate' => 'Escalate and alert leads', 'both' => 'Assign and escalate'];

    public const LIMIT = 100;

    public function run(int $workspace, int $id, bool $manual = false): int
    {
        return DB::transaction(function () use ($workspace, $id, $manual): int {
            Subscriptions::lock($workspace);
            $rule = DB::table('collection_workflows')->where('workspace_id', $workspace)->lockForUpdate()->find($id);
            if (! $rule || ! $rule->active) {
                abort_if($manual, 409, 'Activate this workflow before running it.');

                return 0;
            }
            DB::table('workspace_invoices')->where('workspace_id', $workspace)->where('currency', $rule->currency)->orderBy('id')->lockForUpdate()->pluck('id');
            $business = DB::table('workspaces')->find($workspace);
            $count = 0;
            foreach ($this->preview($business, $rule) as $row) {
                $changes = [];
                foreach ($row['actions'] as $effect => $label) {
                    if ($effect === 'assign') {
                        $changes['agent_id'] = $row['agent'];
                    } else {
                        $changes['stage'] = 'escalated';
                        $changes['review_by'] = now()->addDay();
                    }
                    DB::table('team_events')->insert(['workspace_id' => $workspace, 'invoice_id' => $row['id'], 'actor_id' => $business->owner_id, 'workflow_id' => $id, 'effect' => $effect, 'action' => 'Automation #'.$id.' · '.$rule->name.' · '.mb_substr($label, 0, 240), 'created_at' => now()]);
                }
                if ($changes) {
                    DB::table('team_cases')->updateOrInsert(['invoice_id' => $row['id']], $changes);
                    $count++;
                }
            }
            DB::table('collection_workflows')->where('id', $id)->update(['last_run_at' => now()]);

            return $count;
        }, 3);
    }

    /** @return Collection<int,array{id:int,number:string,balance:int,actions:array<string,string>,agent:?int,reason:string}> */
    public function preview(object $business, object $rule): Collection
    {
        $workspace = $business->id;
        $today = now($business->timezone)->startOfDay();
        $cutoff = $today->copy()->subDays($rule->days)->toDateString();
        $agents = DB::table('team_members')->where('workspace_id', $workspace)->where('role', 'agent')->whereIn('user_id', DB::table('users')->whereNull('suspended_at')->select('id'))->orderBy('user_id')->pluck('email', 'user_id');
        $loads = array_fill_keys($agents->keys()->all(), 0);
        $bills = Ledger::workspaceBalances($workspace)->leftJoin('team_cases as t', 'i.id', '=', 't.invoice_id')->addSelect('t.agent_id', 't.stage')->orderBy('i.due_on')->orderBy('i.id')->get();
        $reviews = DB::table('workspace_recovery')->whereIn('invoice_id', DB::table('workspace_invoices')->where('workspace_id', $workspace)->where('currency', $rule->currency)->select('id'))
            ->whereNull('resolved_at')->whereIn('state', ['confirmed', 'pending'])->select('invoice_id', 'disputed', 'amount', 'balance', 'state', 'promised_on')->get()->groupBy('invoice_id');
        $done = isset($rule->id) ? DB::table('team_events')->where('workflow_id', $rule->id)->get(['invoice_id', 'effect'])->groupBy('invoice_id') : collect();
        foreach ($bills as $bill) {
            if ($bill->balance > 0 && isset($loads[$bill->agent_id])) {
                $loads[$bill->agent_id]++;
            }
        }
        $rows = collect();
        $planned = 0;
        foreach ($bills as $bill) {
            if ($bill->currency !== $rule->currency || $bill->balance <= 0 || $bill->balance < $rule->minimum) {
                continue;
            }
            $entries = $reviews->get($bill->id, collect());
            $disputed = $entries->contains('disputed', true);
            $promise = $entries->first(fn (object $entry): bool => $entry->state === 'confirmed' && $entry->amount && $entry->promised_on && ReceivablesReport::outstandingPromise($entry, (int) $bill->balance) > 0);
            $matches = match ($rule->signal) {
                'missed' => $promise && $promise->promised_on <= $cutoff,
                'dispute' => $disputed,
                'partial' => $bill->paid > 0 && $bill->due_on <= $cutoff,
                'overdue' => $bill->due_on <= $cutoff,
            };
            if (! $matches) {
                continue;
            }
            $reason = match (true) {
                $bill->active_plan_id && $rule->signal !== 'dispute' => 'Active installment plan',
                $bill->stage === 'resolved' => 'Already resolved',
                $rule->signal !== 'dispute' && $disputed => 'Use a dispute rule',
                $rule->signal !== 'dispute' && $promise && $promise->promised_on >= $today->toDateString() => 'Active promise',
                $planned >= self::LIMIT => 'Next batch',
                default => '',
            };
            $previous = $done->get($bill->id, collect())->pluck('effect');
            $actions = [];
            $agent = null;
            if (! $reason) {
                if ($rule->effect !== 'escalate' && ! $bill->agent_id && ! $previous->contains('assign')) {
                    if ($loads) {
                        $agent = array_search(min($loads), $loads, true);
                        $loads[$agent]++;
                        $actions['assign'] = 'Assign to '.$agents[$agent];
                    } else {
                        $reason = 'No joined agents';
                    }
                }
                if ($rule->effect !== 'assign' && (! $bill->stage || $bill->stage === 'open') && ! $previous->contains('escalate')) {
                    $actions['escalate'] = 'Escalate · review in 24h';
                }
                if ($actions) {
                    $planned++;
                } elseif (! $reason) {
                    $reason = 'Already handled';
                }
            }
            $rows->push(['id' => $bill->id, 'number' => $bill->number, 'balance' => (int) $bill->balance, 'actions' => $actions, 'agent' => $agent, 'reason' => $reason]);
        }

        return $rows;
    }
}
