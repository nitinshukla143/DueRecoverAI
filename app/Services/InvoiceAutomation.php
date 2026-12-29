<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceAutomation
{
    public static function capacity(Ledger $ledger, int $customer, string $currency, int $amount, ?int $except = null): void
    {
        $limit = DB::table('customer_policies')->where('customer_id', $customer)->where('currency', $currency)->value('credit_limit');
        if ($limit === null) {
            return;
        }
        $open = DB::query()->fromSub($ledger->balances(), 'b')->where('customer_id', $customer)->where('currency', $currency)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))->sum('balance');
        if ($open + $amount > $limit) {
            throw ValidationException::withMessages(['amount' => "Customer credit limit exceeded in $currency. Review Invoice automation."]);
        }
    }

    public static function issue(Ledger $ledger, int $id, bool $scheduled): ?int
    {
        return DB::transaction(function () use ($ledger, $id, $scheduled): ?int {
            Subscriptions::lock($ledger->workspace->id);
            $query = DB::table('invoice_templates')->where('workspace_id', $ledger->workspace->id)->where('id', $id);
            $template = $query->lockForUpdate()->first();
            abort_unless($template, 404);
            if ($scheduled && (! $template->next_on || $template->next_on > $ledger->today)) {
                return null;
            }
            if (! $scheduled && $template->next_on) {
                throw ValidationException::withMessages(['template' => 'Pause monthly billing before issuing manually.']);
            }
            $date = CarbonImmutable::parse($ledger->today, 'UTC');
            if ($scheduled) {
                $anchor = (int) substr($template->start_on, -2);
                $date = $date->day(min($anchor, $date->daysInMonth));
                if ($date->toDateString() > $ledger->today) {
                    $date = $date->subMonthNoOverflow();
                    $date = $date->day(min($anchor, $date->daysInMonth));
                }
            }
            $cycle = $date;
            $date = CarbonImmutable::parse($ledger->today, 'UTC');
            $day = $date->toDateString();
            $existing = $ledger->invoices()->where('template_id', $id)->where('issued_on', $day)->value('id');
            if (! $existing) {
                $number = 'AUTO-'.$id.'-'.$date->format('Ymd');
                $existing = $ledger->saveInvoice(['customer_id' => $template->customer_id, 'description' => $template->description, 'currency' => $template->currency, 'number' => $number, 'issued_on' => $day, 'due_on' => $date->addDays($template->terms)->toDateString(), 'amount' => Ledger::format($template->amount, $template->currency, false)]);
                $ledger->invoices()->where('id', $existing)->update(['template_id' => $id, 'early_discount' => $template->discount, 'discount_until' => $template->discount ? $date->addDays($template->early_days)->toDateString() : null, 'late_fee' => $template->fee, 'fee_on' => $template->fee ? $date->addDays($template->terms + $template->grace + 1)->toDateString() : null]);
            }
            $next = $cycle->startOfMonth()->addMonth();
            $query->update(['issue' => null, 'updated_at' => now(), 'next_on' => $scheduled ? $next->day(min($anchor, $next->daysInMonth))->toDateString() : null]);

            return $existing;
        }, 3);
    }

    private static function fee(Ledger $ledger, int $id): void
    {
        DB::transaction(function () use ($ledger, $id): void {
            Subscriptions::lock($ledger->workspace->id);
            $invoice = $ledger->invoices()->lockForUpdate()->find($id);
            if (! $invoice?->fee_on || $invoice->fee_on > $ledger->today || ! $invoice->late_fee || $ledger->invoices()->where('fee_for', $id)->exists()) {
                return;
            }
            $paid = DB::table('workspace_payments')->where('invoice_id', $id)->sum('amount');
            if ($invoice->total - $invoice->settlement_credit <= $paid || PaymentPlans::current($id) || InvoiceCheckout::active($id) || RecurringPayments::inFlight($id)
                || DB::table('workspace_recovery')->where('invoice_id', $id)->where('disputed', true)->whereIn('state', ['pending', 'confirmed'])->whereNull('resolved_at')->exists()) {
                return;
            }
            $fee = $ledger->saveInvoice(['customer_id' => $invoice->customer_id, 'currency' => $invoice->currency, 'description' => 'Late fee for '.$invoice->number, 'amount' => Ledger::format($invoice->late_fee, $invoice->currency, false), 'number' => 'FEE-'.$id, 'issued_on' => $ledger->today, 'due_on' => $ledger->today]);
            $ledger->invoices()->where('id', $fee)->update(['fee_for' => $id]);
        }, 3);
    }

    private static function statement(Ledger $ledger, object $policy): void
    {
        $period = substr($ledger->today, 0, 7).'-01';
        $key = ['policy_id' => $policy->id, 'period' => $period];
        if (DB::table('monthly_statements')->where($key)->exists()) {
            return;
        }
        $rows = DB::query()->fromSub($ledger->balances(), 'b')->where('customer_id', $policy->customer_id)->where('currency', $policy->currency)
            ->orderBy('issued_on')->get(['number', 'issued_on', 'due_on', 'currency', 'total', 'paid', 'balance', 'settlement_credit']);
        if ($rows->isEmpty()) {
            return;
        }
        DB::table('monthly_statements')->insertOrIgnore($key + ['snapshot' => Crypt::encryptString(json_encode(['business' => $ledger->workspace->name, 'customer' => $ledger->customers()->where('id', $policy->customer_id)->value('name'), 'rows' => $rows], JSON_THROW_ON_ERROR)), 'created_at' => now()]);
    }

    public static function run(Ledger $ledger): int
    {
        $workspace = $ledger->workspace->id;
        $blocked = 0;
        $templates = DB::table('invoice_templates')->where('workspace_id', $workspace)->where('next_on', '<=', $ledger->today);
        foreach ($templates->lazyById(100) as $template) {
            try {
                self::issue($ledger, $template->id, true);
            } catch (ValidationException $error) {
                DB::table('invoice_templates')->where('id', $template->id)->update(['issue' => mb_substr($error->getMessage(), 0, 255)]);
                $blocked++;
            }
        }
        $fees = $ledger->invoices()->where('fee_on', '<=', $ledger->today)->whereIn('id', DB::query()->fromSub($ledger->balances(), 'b')->where('balance', '>', 0)->select('id'))->whereNotIn('id', $ledger->invoices()->whereNotNull('fee_for')->select('fee_for'));
        foreach ($fees->lazyById(100) as $invoice) {
            try {
                self::fee($ledger, $invoice->id);
            } catch (ValidationException) {
                $blocked++;
            }
        }
        foreach (DB::table('customer_policies')->whereIn('customer_id', $ledger->customers()->select('id'))->where('statements', true)->lazyById(100) as $policy) {
            self::statement($ledger, $policy);
        }

        return $blocked;
    }

    public static function scheduled(): int
    {
        $blocked = 0;
        $workspaces = DB::table('workspaces')->where(function (Builder $query): void {
            $query->whereIn('id', DB::table('invoice_templates')->select('workspace_id'))
                ->orWhereIn('id', DB::table('workspace_customers')->whereIn('id', DB::table('customer_policies')->where('statements', true)->select('customer_id'))->select('workspace_id'));
        });
        foreach ($workspaces->lazyById(100) as $workspace) {
            $owner = User::find($workspace->owner_id);
            if ($owner) {
                $request = (new Request)->setUserResolver(fn () => $owner);
                $blocked += self::run(new Ledger($request, $workspace->id));
            }
        }

        return $blocked;
    }
}
