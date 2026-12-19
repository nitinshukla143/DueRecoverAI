<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DeliveryTracking
{
    private const RANK = ['sent' => 1, 'failed' => 2, 'delivered' => 3, 'read' => 4];

    public static function record(int $workspace, string $channel, string $provider, string $recipient, string $status, CarbonImmutable $at): void
    {
        if (! isset(self::RANK[$status]) || blank($provider) || blank($recipient)) {
            return;
        }
        DB::transaction(function () use ($workspace, $channel, $provider, $recipient, $status, $at) {
            $entries = DB::table('workspace_recovery as r')->join('workspace_invoices as i', 'r.invoice_id', '=', 'i.id')->where('i.workspace_id', $workspace)->select('r.id');
            $query = DB::table('workspace_communications')->whereIn('recovery_id', $entries)->where('live', true)
                ->where('channel', $channel)->where('recipient', strtolower($recipient));
            $delivery = (clone $query)->where('provider_id', $provider)->lockForUpdate()->first();
            if (! $delivery) {
                abort_if($query->where('status', 'sending')->exists(), 503);

                return;
            }
            if ($delivery->provider_id !== $provider || (self::RANK[$delivery->delivery_status] ?? 0) >= self::RANK[$status]) {
                return;
            }
            DB::table('workspace_communications')->where('id', $delivery->id)->update(['delivery_status' => $status, 'delivery_at' => $at->utc()]);
        }, 3);
    }
}
