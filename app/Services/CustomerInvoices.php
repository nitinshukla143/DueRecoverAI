<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CustomerInvoices
{
    public static function accessible(User $user): Builder
    {
        abort_unless($user->hasVerifiedEmail(), 403);

        return DB::table('customer_invoice_links as l')
            ->join('invoice_portals as p', 'p.invoice_id', '=', 'l.invoice_id')
            ->join('workspace_invoices as i', 'i.id', '=', 'l.invoice_id')
            ->join('workspace_customers as c', 'c.id', '=', 'l.customer_id')
            ->join('workspaces as w', 'w.id', '=', 'i.workspace_id')
            ->whereColumn('p.token_hash', 'l.token_hash')->whereColumn('i.customer_id', 'l.customer_id')
            ->whereColumn('c.workspace_id', 'i.workspace_id')->where('l.user_id', $user->id)
            ->whereRaw(DB::connection()->getDriverName() === 'mysql' ? 'cast(c.email as binary) = ?' : 'c.email = ?', [$user->email])->where('p.expires_at', '>', now());
    }

    public static function balances(User $user): Builder
    {
        $invoices = self::accessible($user)->select('i.id', 'i.number', 'i.currency', 'i.total', 'i.due_on', 'i.issued_on', 'i.settlement_credit', 'w.name as business', 'p.expires_at')
            ->selectSub(DB::table('workspace_payments')->whereColumn('invoice_id', 'i.id')->selectRaw('coalesce(sum(amount),0)'), 'paid')
            ->selectSub(DB::table('workspace_recovery')->whereColumn('invoice_id', 'i.id')->where('source', 'Customer portal')->where('disputed', true)->latest('id')->limit(1)->selectRaw("case when resolved_at is not null then 'resolved' else state end"), 'dispute');

        return DB::query()->fromSub($invoices, 'b')->selectRaw('b.*, (cast(total as signed) - cast(settlement_credit as signed) - paid) as balance');
    }
}
