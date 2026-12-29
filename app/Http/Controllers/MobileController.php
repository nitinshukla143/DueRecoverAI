<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\MobileAlerts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class MobileController extends Controller
{
    private function device(Request $request): int
    {
        $id = DB::table('account_sessions')->where('user_id', $request->user()->id)
            ->where('fingerprint', $request->session()->get('account_session.fingerprint'))->whereNull('revoked_at')->value('id');
        abort_unless($id, 403);

        return $id;
    }

    public function store(Request $request, Ledger $ledger): Response
    {
        abort_unless(MobileAlerts::enabled(), 503);
        abort_unless($request->integer('workspace') === $ledger->workspace->id, 409);
        $data = $request->validate([
            'subscription' => 'required|array:endpoint,keys',
            'subscription.endpoint' => ['required', 'string', 'max:2048', 'regex:~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[a-zA-Z0-9._:/?&=%+-]+\z~'],
            'subscription.keys' => 'required|array:p256dh,auth',
            'subscription.keys.p256dh' => ['required', 'string', 'regex:/^B[A-Za-z0-9_-]{86}$/D'],
            'subscription.keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ])['subscription'];
        $row = ['endpoint_hash' => hash('sha256', $data['endpoint']), 'account_session_id' => $this->device($request), 'workspace_id' => $ledger->workspace->id,
            'subscription' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'created_at' => now(), 'updated_at' => now()] + MobileAlerts::counts($ledger->workspace->id, $ledger->workspace->timezone);
        DB::table('mobile_subscriptions')->upsert([$row], ['endpoint_hash'], ['account_session_id', 'workspace_id', 'subscription', 'last_receipt', 'late', 'updated_at']);

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        DB::table('mobile_subscriptions')->where('account_session_id', $this->device($request))->delete();

        return response()->noContent();
    }
}
