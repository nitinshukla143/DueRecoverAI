<?php

namespace App\Jobs;

use App\Services\Retention;
use App\Services\SalesPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendSalesFollowUp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $id) {}

    public function handle(): void
    {
        $query = DB::table('sales_leads')->where('id', $this->id);
        if (! (clone $query)->where('delivery', 'queued')->update(['delivery' => 'sending', 'updated_at' => now()])) {
            return;
        }
        $lead = SalesPipeline::leads()->where('l.id', $this->id)->first();
        $owner = $lead ? DB::table('users')->find($lead->user_id) : null;
        $status = 'skipped';
        if ($owner && SalesPipeline::live() && $owner->email_verified_at && $lead->consent_at && $lead->recipient === Retention::recipient($owner->id, $owner->email)
            && in_array($lead->outcome, ['new', 'qualified', 'proposal'], true) && $lead->due_at <= now()->toDateTimeString() && $lead->due_at >= now()->subDay()->toDateTimeString()) {
            try {
                $url = route('sales');
                $result = Mail::raw("You asked about a DueRecover plan. Sign in to review your request or turn off sales email at $url", fn ($message) => $message->to($owner->email)->subject('Review your DueRecover request'));
                $status = $result ? 'sent' : 'unknown';
            } catch (Throwable) {
                $status = 'unknown';
            }
        }
        $query->where('delivery', 'sending')->update(['delivery' => $status, 'updated_at' => now()]);
    }
}
