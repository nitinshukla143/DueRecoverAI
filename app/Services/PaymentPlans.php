<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PaymentPlans
{
    public const OPEN = ['requested', 'draft', 'offered', 'active'];

    public const CADENCES = ['weekly' => 'Weekly', 'fortnightly' => 'Every two weeks', 'monthly' => 'Monthly'];

    public static function current(int $invoice): ?object
    {
        return DB::table('payment_plans')->where('invoice_id', $invoice)->whereIn('state', self::OPEN)->latest('id')->first();
    }

    /** @return Collection<int,array{due:string,amount:int,remaining:int,status:string}> */
    public static function timeline(object $plan, int $balance, string $today): Collection
    {
        $first = CarbonImmutable::parse($plan->first_due, 'UTC');
        $principal = $plan->balance - $plan->credit;
        $received = in_array($plan->state, ['active', 'completed'], true) ? max(0, $principal - $balance) : 0;
        $rows = collect();
        for ($i = 0; $i < $plan->parts; $i++) {
            $due = (match ($plan->cadence) {
                'weekly' => $first->addWeeks($i),
                'fortnightly' => $first->addWeeks(2 * $i),
                'monthly' => $first->addMonthsNoOverflow($i),
            })->toDateString();
            $amount = intdiv($principal, $plan->parts) + (int) ($i < $principal % $plan->parts);
            $remaining = max(0, $amount - $received);
            $received = max(0, $received - $amount);
            $status = match (true) {
                ! $remaining => 'Paid',
                $plan->state !== 'active' => 'Proposed',
                $due < $today => 'Missed',
                $due === $today => 'Due today',
                $remaining < $amount => 'Partial',
                default => 'Upcoming',
            };
            $rows->push(compact('due', 'amount', 'remaining', 'status'));
        }

        return $rows;
    }

    /** @return Collection<int,int> */
    public static function missed(Ledger $ledger): Collection
    {
        return DB::table('payment_plans as p')->joinSub($ledger->balances(), 'b', 'p.invoice_id', '=', 'b.id')
            ->where('p.state', 'active')->where('p.first_due', '<', $ledger->today)
            ->select('p.*', 'b.balance as outstanding')->get()
            ->filter(fn (object $item): bool => self::timeline($item, $item->outstanding, $ledger->today)->contains('status', 'Missed'))->pluck('id');
    }

    public static function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['plan' => $message]);
        }
    }

    private static function validateTerms(object $workspace, object $plan): void
    {
        $today = CarbonImmutable::now($workspace->timezone)->startOfDay();
        $rows = self::timeline($plan, $plan->balance, $today->toDateString());
        self::check(! $plan->discount || $plan->credit > 0, 'That discount is below one currency unit of precision.');
        self::check($plan->parts <= $workspace->plan_limit && $plan->discount <= $workspace->discount_limit, 'Terms exceed the current settlement limits.');
        self::check($plan->first_due >= $today->toDateString() && $rows->last()['due'] <= $today->addDays($workspace->term_limit)->toDateString(), 'Choose future dates within the settlement window.');
        self::check($plan->balance - $plan->credit >= $plan->parts, 'Every installment must be at least one minor currency unit.');
    }

    public static function propose(object $workspace, object $invoice, array $input, string $source): void
    {
        $terms = Validator::make($input, ['parts' => 'required|integer|min:1|max:12', 'cadence' => 'required|in:weekly,fortnightly,monthly', 'discount' => 'required|integer|min:0|max:50', 'first_due' => 'required|date_format:Y-m-d'])->validate();
        $current = self::current($invoice->id);
        self::check($invoice->balance > 0 && ! $invoice->active_plan_id, 'This invoice is settled or already on a plan.');
        self::check(($current?->id ?? 0) === (int) ($input['previous'] ?? 0), 'The proposal changed. Refresh before continuing.');
        if ($source === 'Customer') {
            self::check(! $current || $current->state === 'offered', 'A proposal is already under review.');
            $terms['discount'] = 0;
        }
        $terms += ['invoice_id' => $invoice->id, 'source' => $source, 'state' => $source === 'Customer' ? 'requested' : 'draft', 'balance' => $invoice->balance, 'credit' => intdiv($invoice->balance * $terms['discount'], 100)];
        self::validateTerms($workspace, (object) $terms);
        if ($current) {
            DB::table('payment_plans')->where('id', $current->id)->update(['state' => 'replaced', 'updated_at' => now()]);
        }
        DB::table('payment_plans')->insert($terms + ['created_at' => now(), 'updated_at' => now()]);
    }

    public static function decide(object $workspace, object $invoice, int $id, string $action): void
    {
        $plan = self::current($invoice->id);
        self::check($plan && $plan->id === $id, 'Proposal changed. Refresh before continuing.');
        $change = match ($action) {
            'approve' => ['state' => 'offered', 'approved_by' => $workspace->owner_id, 'approved_at' => now()],
            'withdraw' => ['state' => 'withdrawn'],
            'decline' => ['state' => 'declined'],
            'accept' => ['state' => 'active', 'accepted_at' => now()],
        };
        $allowed = match ($action) {
            'approve' => ['draft', 'requested'],
            'withdraw' => ['requested', 'draft', 'offered'],
            'decline','accept' => ['offered'],
        };
        self::check(in_array($plan->state, $allowed, true), 'That decision is no longer available.');
        if (in_array($action, ['approve', 'accept'], true)) {
            self::validateTerms($workspace, $plan);
            self::check($invoice->balance == $plan->balance && ! $invoice->active_plan_id, 'Balance changed. Review a fresh proposal.');
            self::check(! $plan->credit || ! DB::table('accounting_links')->where('invoice_id', $invoice->id)->exists(), 'Apply discounts in the linked accounting system first.');
            $entries = DB::table('workspace_recovery')->where('invoice_id', $invoice->id)->whereNull('resolved_at')->whereIn('state', ['pending', 'confirmed'])->get();
            self::check(! $entries->contains(fn (object $entry): bool => $entry->disputed || ($entry->state === 'confirmed' && $entry->amount)), 'Resolve the open dispute or close the existing promise first.');
            $orders = DB::table('invoice_checkouts')->where('invoice_id', $invoice->id)->whereIn('status', ['opening', 'pending', 'unknown', 'review'])->get();
            self::check(! $orders->contains(fn (object $order): bool => in_array($order->status, ['review', 'unknown'], true) || $order->expires_at > now()->toDateTimeString()), 'Check the pending online payment before continuing.');
        }
        if ($action === 'accept') {
            self::check($plan->approved_by === $workspace->owner_id, 'Owner approval is required.');
            DB::table('workspace_invoices')->where('id', $invoice->id)->update(['settlement_credit' => $plan->credit, 'active_plan_id' => $plan->id, 'updated_at' => now()]);
            DB::table('workspace_communications')->whereIn('recovery_id', DB::table('workspace_recovery')->where('invoice_id', $invoice->id)->select('id'))->where('status', 'scheduled')->update(['status' => 'cancelled', 'reason' => 'Payment plan accepted', 'updated_at' => now()]);
        }
        DB::table('payment_plans')->where('id', $id)->update($change + ['updated_at' => now()]);
    }

    public static function receipt(object $invoice, int $balance): void
    {
        DB::table('payment_plans')->where('invoice_id', $invoice->id)->whereIn('state', ['draft', 'requested', 'offered'])->update(['state' => 'stale', 'updated_at' => now()]);
        if (! $balance && $invoice->active_plan_id) {
            DB::table('payment_plans')->where('id', $invoice->active_plan_id)->update(['state' => 'completed', 'updated_at' => now()]);
            DB::table('workspace_invoices')->where('id', $invoice->id)->update(['active_plan_id' => null, 'updated_at' => now()]);
        }
    }
}
