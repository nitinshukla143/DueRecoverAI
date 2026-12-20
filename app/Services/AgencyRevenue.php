<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgencyRevenue
{
    public static function nextDate(string $date, int $day): string
    {
        $month = CarbonImmutable::parse($date, 'UTC')->startOfMonth();

        return $month->day(min($day, $month->daysInMonth))->toDateString();
    }

    public function issue(int $id, int $home): ?int
    {
        return DB::transaction(function () use ($id, $home): ?int {
            $workspace = DB::table('workspaces')->lockForUpdate()->find($home);
            $contract = DB::table('agency_contracts')->where('home_id', $home)->where('enabled', true)->lockForUpdate()->find($id);
            if (! $workspace || ! $contract) {
                return null;
            }
            $today = now($workspace->timezone)->toDateString();
            if ($contract->next_on > $today) {
                return null;
            }
            $business = DB::table('workspaces')->where('owner_id', $workspace->owner_id)->find($contract->business_id);
            $customer = DB::table('workspace_customers')->where('workspace_id', $home)->find($contract->customer_id);
            if (! $business || ! $customer || Agency::primary($workspace->owner_id) !== $home || $business->agency_fee != $contract->fee || $business->fee_currency !== $contract->currency) {
                throw ValidationException::withMessages(['contract' => 'Review the client, currency and fee before rebilling.']);
            }
            $period = substr($contract->next_on, 0, 7);
            $number = 'AG-'.$id.'-'.str_replace('-', '', $period);
            if (DB::table('workspace_invoices')->where('workspace_id', $home)->where('number', $number)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoice number already in use. Review the ledger.']);
            }
            Subscriptions::check($workspace, 'invoices');
            $invoice = DB::table('workspace_invoices')->insertGetId([
                'workspace_id' => $home, 'customer_id' => $contract->customer_id, 'number' => $number,
                'description' => 'Monthly agency services · '.$period, 'issued_on' => $today, 'due_on' => CarbonImmutable::parse($today)->addDays($contract->terms)->toDateString(),
                'currency' => $contract->currency, 'total' => $contract->fee, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('agency_cycles')->insert(['invoice_id' => $invoice, 'contract_id' => $id, 'period' => $period, 'basis' => $contract->basis, 'reseller' => $contract->reseller, 'created_at' => now(), 'updated_at' => now()]);
            RecurringPayments::schedule($contract, $invoice, $period, $today, $workspace->timezone);
            $next = CarbonImmutable::parse($contract->next_on)->startOfMonth()->addMonth()->toDateString();
            DB::table('agency_contracts')->where('id', $id)->update(['next_on' => self::nextDate($next, $contract->billing_day), 'issue' => null, 'updated_at' => now()]);

            return $invoice;
        }, 3);
    }

    public function cycles(int $home, ?int $id = null): Collection
    {
        $receipts = DB::table('workspace_payments')->whereIn('invoice_id', DB::table('workspace_invoices')->where('workspace_id', $home)->select('id'))->selectRaw('invoice_id, sum(amount) as collected')->groupBy('invoice_id');
        $adjustments = DB::table('payment_cases as f')->join('workspace_payments as w', 'w.id', '=', 'f.payment_id')->selectRaw("w.invoice_id, sum(case when f.state in ('succeeded','lost') then f.amount else 0 end) as reversed, max(f.open) as held")->groupBy('w.invoice_id');
        $payouts = DB::table('agency_payouts')->where('home_id', $home)->selectRaw("cycle_id, sum(case when state='paid' then amount else 0 end) as paid_out, sum(case when state in ('approved','processing','unknown') then amount else 0 end) as reserved")->groupBy('cycle_id');

        return DB::table('agency_cycles as y')->join('agency_contracts as a', 'a.id', '=', 'y.contract_id')
            ->join('workspace_invoices as i', 'i.id', '=', 'y.invoice_id')->where('a.home_id', $home)->where('i.workspace_id', $home)
            ->leftJoinSub($adjustments, 'f', 'f.invoice_id', '=', 'i.id')->leftJoinSub($receipts, 'r', 'r.invoice_id', '=', 'i.id')->leftJoinSub($payouts, 'p', 'p.cycle_id', '=', 'y.id')
            ->when($id !== null, fn ($q) => $q->where('y.id', $id))
            ->select('y.*', 'i.currency', 'i.total', 'i.number', 'i.settlement_credit', 'a.business_id')
            ->selectRaw('coalesce(f.held,0) as held,coalesce(f.reversed,0) as reversed,coalesce(r.collected,0) as collected,coalesce(p.paid_out,0) as paid_out,coalesce(p.reserved,0) as reserved')
            ->orderByDesc('y.id')->get()->each(function (object $row): void {
                $row->due = $row->total - $row->settlement_credit - $row->collected;
                $row->collected -= (int) $row->reversed;
                $row->earned = intdiv((int) $row->collected * $row->basis + 5000, 10000);
                $row->available = $row->earned - $row->reserved - $row->paid_out;
                $row->net = $row->collected - $row->earned;
                if ($row->held) {
                    $row->available = min(0, $row->available);
                }
            });
    }

    public function totals(Collection $cycles): Collection
    {
        return $cycles->groupBy('currency')->map(function (Collection $rows): array {
            $totals = [];
            foreach (['total', 'collected', 'due', 'earned', 'reserved', 'paid_out', 'available', 'net'] as $key) {
                $totals[$key] = $rows->sum($key);
            }

            return $totals;
        });
    }
}
