<?php

namespace App\Http\Middleware;

use App\Services\AccountSecurity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CheckAccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $marker = $request->session()->get('account_session');
        $allowed = AccountSecurity::allowed($user, $request);
        $valid = false;
        if ($allowed) {
            if (! $marker || $marker['user'] !== $user->id) {
                if (! (int) $user->security_version || (Auth::viaRemember() && ! $user->login_code && ! $user->authenticator_secret)) {
                    AccountSecurity::start($user, $request, false);
                    $valid = true;
                }
            } elseif ($marker['version'] === (int) $user->security_version) {
                $query = DB::table('account_sessions')->where('user_id', $user->id)->where('fingerprint', $marker['fingerprint'])->whereNull('revoked_at');
                $session = $query->first();
                $valid = (bool) $session;
                if ($session && $session->last_seen < now()->subMinute()->toDateTimeString()) {
                    $query->update(['last_seen' => now(), 'address' => $request->ip() ?? 'unknown']);
                }
            }
        }
        if (! $valid) {
            AccountSecurity::log($user, $request, $user->suspended_at ? 'Suspended session blocked' : ($allowed ? 'Revoked session blocked' : 'Address blocked'), true);
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Sign in again.'], 401) : to_route('login')->withErrors(['email' => 'Session ended. Sign in from an allowed network.']);
        }

        return $next($request);
    }
}
