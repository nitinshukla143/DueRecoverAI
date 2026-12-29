<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

class MobileAlerts
{
    public function __construct(private ?ClientInterface $transport = null) {}

    public static function enabled(): bool
    {
        return filled(config('services.push.public')) && filled(config('services.push.private')) && filled(config('services.push.subject'));
    }

    public static function active(): Builder
    {
        return DB::table('mobile_subscriptions as m')->join('account_sessions as a', 'a.id', '=', 'm.account_session_id')
            ->join('workspaces as w', 'w.id', '=', 'm.workspace_id')->whereColumn('w.owner_id', 'a.user_id')
            ->whereNull('a.revoked_at')->where('a.last_seen', '>=', now()->subMinutes(config('session.lifetime')));
    }

    /** @return array{last_receipt:int,late:int} */
    public static function counts(int $workspace, string $timezone): array
    {
        $last = DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->where('i.workspace_id', $workspace)->max('p.id');
        $late = DB::query()->fromSub(Ledger::workspaceBalances($workspace), 'b')->where('balance', '>', 0)->where('due_on', '<', now($timezone)->toDateString())->count();

        return ['last_receipt' => (int) $last, 'late' => $late];
    }

    /** @param array{endpoint:string,keys:array{auth:string,p256dh:string}} $subscription */
    public function send(array $subscription, bool $paid, bool $late): int
    {
        $push = new WebPush(['VAPID' => ['subject' => config('services.push.subject'), 'publicKey' => config('services.push.public'), 'privateKey' => config('services.push.private')]], ['TTL' => 300], $this->transport ?? new Client(['allow_redirects' => false, 'timeout' => 8, 'connect_timeout' => 4]));
        $result = $push->sendOneNotification(Subscription::create($subscription + ['contentEncoding' => 'aes128gcm']), json_encode(compact('paid', 'late'), JSON_THROW_ON_ERROR));

        return $result->isSuccess() ? 200 : ($result->isSubscriptionExpired() ? 410 : 503);
    }
}
