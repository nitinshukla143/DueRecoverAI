<?php

namespace App\Console\Commands;

use App\Services\RecurringPayments;
use App\Services\ResellerPayout;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('agency:collect {--reconcile : Only check existing payment and payout states}')]
#[Description('Collect authorized agency invoices or reconcile provider results')]
class ProcessRecurringPayments extends Command
{
    public function handle(RecurringPayments $payments, ResellerPayout $payouts): int
    {
        $failed = false;
        $reconcile = $this->option('reconcile');
        DB::table('payment_mandates')->where('state', 'pending')->where('created_at', '<', now()->subDay())->update(['state' => 'expired', 'updated_at' => now()]);
        $charges = DB::table('recurring_charges');
        if ($reconcile) {
            $charges->whereIn('state', ['processing', 'unknown'])->whereNotNull('intent')->where('updated_at', '<', now()->subMinutes(5));
        } else {
            $charges->whereIn('state', ['scheduled', 'retry'])->where('next_at', '<=', now());
        }
        foreach ($charges->lazyById(50) as $row) {
            try {
                if ($reconcile) {
                    $payments->refresh($row);
                } else {
                    $payments->collect($row->id);
                }
            } catch (Throwable $error) {
                $this->warn('Review collection '.$row->id);
                $failed = true;
            }
        }
        if ($reconcile && filled(config('billing.payouts.home'))) {
            $rows = DB::table('agency_payouts')->where('home_id', config('billing.payouts.home'))->where('method', 'razorpayx')->whereIn('state', ['processing', 'unknown'])->whereNotNull('provider_id');
            foreach ($rows->lazyById(50) as $row) {
                try {
                    $payouts->act($row->home_id, $row->id, 'check', null);
                } catch (Throwable $error) {
                    $this->warn('Review transfer '.$row->id);
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
