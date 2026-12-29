<?php

namespace App\Http\Controllers;

use App\Console\Commands\MonitorOperations;
use App\Services\RevenueInsights;
use App\Services\Subscriptions;
use App\Services\WorkspaceGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function __invoke(RevenueInsights $insights): View
    {
        $active = Subscriptions::active()->selectRaw('workspace_id,max(id) as latest')->groupBy('workspace_id');
        $workspaces = DB::table('workspaces as w')->join('users as u', 'u.id', '=', 'w.owner_id')
            ->leftJoinSub($active, 'a', 'a.workspace_id', '=', 'w.id')
            ->leftJoin('workspace_subscriptions as s', 's.id', '=', 'a.latest')
            ->select('w.id', 'w.name', 'u.email', 's.plan', 's.provider', 's.paid_until')
            ->selectSub(DB::table('workspace_customers')->whereColumn('workspace_id', 'w.id')->selectRaw('count(*)'), 'customers')
            ->selectSub(DB::table('workspace_invoices')->whereColumn('workspace_id', 'w.id')->selectRaw('count(*)'), 'invoices')
            ->orderByDesc('w.id')->paginate(20);
        $paid = Subscriptions::active()->distinct()->count('workspace_id');
        $revenue = DB::table('workspace_billing_events')->where('type', 'paid')
            ->selectRaw('currency,sum(amount) as total,count(*) as charges')->groupBy('currency')->get();
        $failures = DB::table('workspace_billing_events')->where('type', 'failed')->count();

        $requests = DB::table('workspace_requests as r')->join('workspaces as w', 'w.id', '=', 'r.workspace_id')->whereNull('r.closed_at')->select('r.*', 'w.name')->oldest('r.id')->paginate(15, ['*'], 'requests');
        $metrics = [
            'Registrations' => DB::table('users')->count(),
            'Referred signups' => DB::table('users')->whereNotNull('referral')->count(),
            'Trials started' => DB::table('users')->whereNotNull('trial_ends_at')->count(),
            'Invoicing workspaces' => DB::table('workspace_invoices')->distinct()->count('workspace_id'),
            'Workspaces with receipts' => DB::table('workspace_payments as p')->join('workspace_invoices as i', 'p.invoice_id', '=', 'i.id')->distinct()->count('i.workspace_id'),
            'Reminder scheduler overdue or unknown' => cache('operations:reminders', 0) < now()->subMinutes(5)->timestamp ? 1 : 0,
            'Uncertain deliveries' => DB::table('workspace_communications')->where('status', 'unknown')->count(),
            'Linked renewals awaiting payment over a day' => DB::table('workspace_subscriptions')->where('status', 'awaiting')->where('updated_at', '<', now()->subDay())->count(),
            'Recovery AI results rejected or discarded' => DB::table('workspace_ai_usage')->whereIn('outcome', ['invalid', 'discarded'])->count(),
            'Failed jobs' => DB::table('failed_jobs')->count(),
            'Database jobs waiting over 5 min' => DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(5)->timestamp)->count(),
        ];

        $creditRevenue = DB::table('credit_orders')->where('status', 'paid')->groupBy('channel', 'currency')->selectRaw('channel,currency,sum(amount) as gross,sum(units) as units,count(*) as purchases')->get();
        $holds = DB::table('credit_usage')->where('status', 'held')->where('created_at', '<', now()->subMinutes(10))->oldest('id')->paginate(10, ['*'], 'holds');

        $seconds = config('operations.cache_seconds');
        $retention = $seconds ? cache()->remember('admin:revenue:v1', $seconds, fn () => $insights->report()) : $insights->report();
        $operations = MonitorOperations::checks();

        $campaigns = DB::table('retention_notices')->selectRaw("campaign,count(*) as total,sum(case when status='sent' then 1 else 0 end) as sent,count(reviewed_at) as reviewed,sum(case when status in ('unknown','sending') then 1 else 0 end) as uncertain")->groupBy('campaign')->get();
        $reasons = DB::table('workspace_subscriptions')->whereNotNull('cancel_reason')->selectRaw('cancel_reason,count(*) as total')->groupBy('cancel_reason')->get();
        $bonuses = DB::table('workspace_subscriptions')->whereNotNull('bonus_at')->sum('bonus_units');

        $activation = $seconds ? cache()->remember('admin:activation:v1', $seconds, fn () => app(WorkspaceGuide::class)->analytics()) : app(WorkspaceGuide::class)->analytics();

        return view('admin', compact('operations', 'activation', 'campaigns', 'reasons', 'bonuses', 'retention', 'creditRevenue', 'holds', 'metrics', 'requests', 'workspaces', 'paid', 'revenue', 'failures'));
    }
}
