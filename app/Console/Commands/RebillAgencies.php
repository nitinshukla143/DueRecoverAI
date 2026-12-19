<?php

namespace App\Console\Commands;

use App\Services\AgencyRevenue;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

#[Signature('agency:rebill')]
#[Description('Issue one due monthly service invoice per active client agreement')]
class RebillAgencies extends Command
{
    public function handle(AgencyRevenue $revenue): int
    {
        $failed = false;
        foreach (DB::table('agency_contracts')->where('enabled', true)->where('next_on', '<=', now('UTC')->addDay()->toDateString())->lazyById(100) as $contract) {
            try {
                $revenue->issue($contract->id, $contract->home_id);
            } catch (Throwable $error) {
                $message = $error instanceof ValidationException ? collect($error->errors())->flatten()->first() : 'Check the billing configuration and application log.';
                DB::table('agency_contracts')->where('id', $contract->id)->where('next_on', $contract->next_on)->update(['issue' => $message, 'updated_at' => now()]);
                if (! $error instanceof ValidationException) {
                    report($error);
                }
                $this->warn('Review agreement '.$contract->id);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
