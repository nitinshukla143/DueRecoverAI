<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountSecurity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ConfirmDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($request->routeIs('device.store')) {
            $expires = $request->session()->pull('device.expires');
            abort_unless($expires && $expires > now()->timestamp, 403);
        } else {
            $request->validate(['current_password' => 'required|string|current_password', 'factor' => 'nullable|string|max:32']);
            DB::transaction(function () use ($request, $user): void {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                abort_if($locked->password !== $user->password || (int) $locked->security_version !== (int) $user->security_version, 409);
                if ($locked->authenticator_secret) {
                    abort_unless(AccountSecurity::consume($locked, (string) $request->input('factor')), 403);
                    $locked->save();
                }
            });
        }
        $response = $next($request);
        if ($response->isSuccessful()) {
            if ($request->routeIs('device.enroll')) {
                $request->session()->put('device.expires', now()->timestamp + 120);
            } else {
                AccountSecurity::log($user, $request, $request->routeIs('device.store') ? 'Passkey registered' : 'Passkey removed');
            }
        }

        return $response;
    }
}
