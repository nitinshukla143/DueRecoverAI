<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WorkspaceGuide
{
    public const Templates = [
        'freelance' => ['label' => 'Freelance services', 'description' => 'Project milestone', 'days' => 14, 'tip' => 'Use a separate invoice number for each approved milestone.'],
        'agency' => ['label' => 'Creative agency', 'description' => 'Monthly service retainer', 'days' => 30, 'tip' => 'Confirm the purchase order and billing contact before following up.'],
        'accounting' => ['label' => 'Accounting services', 'description' => 'Monthly bookkeeping services', 'days' => 15, 'tip' => 'Keep each client business in its own workspace when managing books on its behalf.'],
        'trade' => ['label' => 'Wholesale and distribution', 'description' => 'Goods supplied', 'days' => 30, 'tip' => 'Reconcile bank receipts against the delivery reference before sending a reminder.'],
        'consulting' => ['label' => 'Consulting', 'description' => 'Consulting engagement', 'days' => 21, 'tip' => 'Check billable dates and the client’s approval process before invoicing.'],
    ];

    public static function template(?string $key): ?array
    {
        return self::Templates[$key] ?? null;
    }

    public function progress(Ledger $ledger, array $summary): array
    {
        $workspace = $ledger->workspace;
        $stats = $summary['stats'];
        $first = $summary['pending']->first();
        $recovery = $summary['recovery'];
        $checks = [
            'Set business defaults' => [true, route('workspaces.edit', $workspace->id)],
            'Verify your email' => [auth()->user()->hasVerifiedEmail(), '#account-security'],
            'Complete the practice tour' => [(bool) $workspace->tour_completed_at, route('guide', ['step' => 1])],
            'Add a customer' => [$stats->isNotEmpty() || $ledger->customers()->exists(), route('customers')],
            'Save or import an invoice' => [$stats->isNotEmpty(), route('invoices.create')],
        ];
        $done = count(array_filter($checks, fn (array $check): bool => $check[0]));
        $next = match (true) {
            $stats->isEmpty() => ['Add your first invoice', route('invoices.create')],
            $recovery->disputes > 0 => ['Review disputed invoices', route('intelligence', ['group' => 'review'])],
            $recovery->awaiting > 0 => ['Review pending drafts and replies', route('recovery')],
            $recovery->missed > 0 => ['Check missed promises', route('intelligence')],
            ! $first => ['Review your recorded receipts', route('weekly')],
            $first->due_on < $ledger->today => ['Review overdue balances', route('intelligence', ['currency' => $first->currency])],
            default => ['Check the next invoice due', route('invoices.show', $first->id)],
        };

        return compact('checks', 'done', 'next');
    }

    public function analytics(): array
    {
        $bills = DB::table('workspace_invoices')->groupBy('workspace_id')->selectRaw('workspace_id,min(created_at) as first_bill');
        $rows = DB::table('workspaces as w')->leftJoinSub($bills, 'b', 'w.id', '=', 'b.workspace_id')
            ->select('w.created_at', 'w.industry', 'w.tour_completed_at', 'b.first_bill')->cursor();
        $cutoff = now()->subDays(7);
        $groups = [];
        foreach ($rows as $row) {
            $label = self::template($row->industry)['label'] ?? 'Other / unspecified';
            $groups[$label] ??= ['total' => 0, 'tour' => 0, 'invoice' => 0, 'eligible' => 0, 'activated' => 0];
            $groups[$label]['total']++;
            $groups[$label]['tour'] += (int) filled($row->tour_completed_at);
            $groups[$label]['invoice'] += (int) filled($row->first_bill);
            if ($row->created_at && ($created = Carbon::parse($row->created_at))->lte($cutoff)) {
                $groups[$label]['eligible']++;
                if ($row->first_bill && Carbon::parse($row->first_bill)->betweenIncluded($created, $created->copy()->addDays(7))) {
                    $groups[$label]['activated']++;
                }
            }
        }
        ksort($groups);

        return $groups;
    }
}
