<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function index(Request $request, array $codes = [], ?string $setup = null): View
    {
        $user = $request->user();
        $sessions = DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->where('last_seen', '>=', now()->subMinutes(config('session.lifetime')))->latest('last_seen')->latest('id')->paginate(10, ['*'], 'session_page');
        $events = DB::table('account_events')->where('user_id', $user->id)->latest('id')->paginate(20, ['*'], 'event_page');

        $devices = $user->passkeys()->latest('id')->paginate(10, ['id', 'name', 'last_used_at'], 'device_page');

        return view('security', compact('devices', 'user', 'sessions', 'events', 'codes', 'setup'));
    }

    public function update(Request $request): View|RedirectResponse
    {
        $request->validate(['current_password' => 'required|string|current_password', 'action' => 'required|in:begin,confirm,disable,regenerate,ips,revoke,others', 'factor' => 'nullable|string|max:32', 'allowed_ips' => 'present_if:action,ips|nullable|string|max:1200', 'device' => 'required_if:action,revoke|integer']);
        $action = $request->input('action');
        $codes = [];
        $setup = null;
        DB::transaction(function () use ($request, $action, &$codes, &$setup): void {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless((int) $user->security_version === $request->session()->get('account_session.version') && $user->password === $request->user()->password, 409);
            $enabled = (bool) $user->authenticator_secret;
            abort_if($enabled && in_array($action, ['begin', 'confirm']) || ! $enabled && in_array($action, ['regenerate', 'disable']), 409);
            if ($action === 'begin') {
                $secret = base64_encode(random_bytes(20));
                $request->session()->put('enrollment', [$user->id, (int) $user->security_version, now()->timestamp + 600, Crypt::encryptString($secret)]);
                $setup = AccountSecurity::setupKey($secret);

                return;
            }
            if ($action === 'confirm') {
                $pending = $request->session()->get('enrollment');
                if (! $pending || $pending[0] !== $user->id || $pending[1] !== (int) $user->security_version || $pending[2] <= now()->timestamp) {
                    throw ValidationException::withMessages(['factor' => 'Setup expired. Start again.']);
                }
                $user->authenticator_secret = Crypt::decryptString($pending[3]);
                $user->login_code = false;
            }
            if ($user->authenticator_secret && ! AccountSecurity::consume($user, (string) $request->input('factor'))) {
                throw ValidationException::withMessages(['factor' => 'Invalid or used code. Wait for a new code and retry.']);
            }
            if ($user->isDirty('recovery_codes')) {
                AccountSecurity::log($user, $request, 'Recovery code used', true);
            }
            if (in_array($action, ['confirm', 'regenerate'])) {
                $codes = array_map(fn (int $i): string => Str::random(20), range(1, 8));
                $user->recovery_codes = array_map(fn (string $code): string => hash('sha256', $code), $codes);
            } elseif ($action === 'disable') {
                $user->authenticator_secret = null;
                $user->authenticator_counter = null;
                $user->recovery_codes = null;
            } elseif ($action === 'ips') {
                $user->allowed_ips = AccountSecurity::addresses((string) $request->input('allowed_ips'), $request);
            }
            if ($action === 'revoke') {
                $changed = DB::table('account_sessions')->where('user_id', $user->id)->where('id', $request->integer('device'))->where('fingerprint', '!=', $request->session()->get('account_session.fingerprint'))->whereNull('revoked_at')->update(['revoked_at' => now()]);
                abort_unless($changed, 404);
                $user->remember_token = Str::random(60);
                $user->save();
            } else {
                AccountSecurity::rotate($user, $request);
            }
            $request->session()->forget('enrollment');
            AccountSecurity::log($user, $request, match ($action) {
                'confirm' => 'Authenticator enabled','regenerate' => 'Recovery codes replaced','disable' => 'Authenticator disabled','ips' => 'Allowed networks changed','revoke' => 'Session revoked','others' => 'Other sessions revoked'
            });
        });
        $request->user()->refresh();

        return $codes || $setup ? $this->index($request, $codes, $setup) : to_route('security')->with('status', 'Account security updated.');
    }
}
