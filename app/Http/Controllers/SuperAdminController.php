<?php

namespace App\Http\Controllers;

use App\Services\Subscriptions;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function __invoke(): View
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

        return view('admin',compact('workspaces','paid','revenue','failures'));
    }
}
