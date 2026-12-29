<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\Affiliates;
use App\Services\WorkspaceAccess;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Passkeys;

class AuthController extends Controller
{
    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'min:10', 'confirmed',
            function (string $attribute, string $value, \Closure $fail): void {
                if (strlen($value) > 72) {
                    $fail('The password must fit within 72 bytes. Some characters use multiple bytes.');
                }
            },
        ];
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => $this->passwordRules(),
        ]);

        $intent = $request->validate(['requested_plan' => ['nullable', Rule::in(array_keys(config('billing.plans')))], 'referral' => ['nullable', 'regex:/^[a-zA-Z0-9_-]{1,40}$/D']]);
        $user = User::make($data);
        DB::transaction(function () use ($user, $intent, $request): void {
            $user->forceFill($intent)->save();
            Affiliates::attribute($user, $request->session()->get('affiliate_link'));
        });
        $request->session()->forget('affiliate_link');
        Auth::login($user);
        $request->session()->regenerate();

        AccountSecurity::start($user, $request);

        if ($request->boolean('customer')) {
            $request->session()->forget('url.intended');

            return to_route('customer.index');
        }

        return to_route('onboarding');
    }

    public function login(Request $request): RedirectResponse
    {
        if ($request->has('login_code')) {
            $request->validate(['login_code' => 'required|string|max:32']);
            $key = $request->session()->pull('challenge_key');
            $request->session()->forget('challenge_app');
            $record = $key ? Cache::lock($key.':consume', 10)->get(fn () => Cache::pull($key)) : null;
            $user = $record ? DB::transaction(function () use ($record, $request): ?User {
                $user = User::lockForUpdate()->find($record['id']);
                if (! $user || ! AccountSecurity::allowed($user, $request) || ($record['version'] ?? null) !== (int) $user->security_version || $user->email !== $record['email'] || ! hash_equals($record['password'], hash('sha256', $user->password))) {
                    return null;
                }
                $factor = $request->input('login_code');
                $valid = $user->authenticator_secret
                    ? AccountSecurity::consume($user, $factor)
                    : $user->login_code && $user->hasVerifiedEmail() && isset($record['code']) && Hash::check($factor, $record['code']);
                if (! $valid) {
                    AccountSecurity::failed($user, $request);

                    return null;
                }
                if ($user->isDirty('recovery_codes')) {
                    AccountSecurity::log($user, $request, 'Recovery code used', true);
                }
                $user->save();

                return $user;
            }) : null;
            if (! $user) {
                return to_route('login')->withErrors(['email' => 'Invalid or expired code. Sign in again.']);
            }
            Auth::login($user);
            AccountSecurity::start($user, $request);
            $request->session()->regenerate();

            return redirect()->intended(WorkspaceAccess::landing($request->user()));
        }
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $request->session()->forget(['challenge_key', 'challenge_app']);
        $challenge = null;
        $blocked = false;
        $loggedIn = Auth::attemptWhen($credentials, function (User $user) use (&$challenge, &$blocked, $request): bool {
            if (! AccountSecurity::allowed($user, $request)) {
                AccountSecurity::log($user, $request, $user->suspended_at ? 'Suspended login blocked' : 'Address blocked', true);
                $blocked = true;

                return false;
            }
            if (! $user->login_code && ! $user->authenticator_secret) {
                return true;
            }
            $challenge = $user;

            return false;
        }, $request->boolean('remember'));
        if ($challenge) {
            return $this->challenge($request, $challenge);
        }
        if (! $loggedIn) {
            if (! $blocked && ($existing = User::where('email', $credentials['email'])->first())) {
                AccountSecurity::failed($existing, $request);
            }

            return back()->withInput($request->only('email'))->withErrors(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate();
        AccountSecurity::start($request->user(), $request);

        return redirect()->intended(WorkspaceAccess::landing($request->user()));
    }

    private function challenge(Request $request, User $challenge): RedirectResponse
    {
        if (! $challenge->authenticator_secret && (! $challenge->hasVerifiedEmail() || config('mail.default') !== 'smtp')) {
            return back()->withErrors(['email' => 'Secure sign-in unavailable. Contact support.']);
        }
        $code = (string) random_int(100000, 999999);
        $key = 'login-code:'.Str::uuid();
        if (! $challenge->authenticator_secret) {
            Mail::raw("Sign-in code $code. It expires in five minutes. Never share this code.", fn ($mail) => $mail->to($challenge->email)->subject('DueRecover sign-in'));
        }
        $request->session()->put('challenge_app', (bool) $challenge->authenticator_secret);
        Cache::put($key, ['id' => $challenge->id, 'email' => $challenge->email, 'password' => hash('sha256', $challenge->password), 'version' => (int) $challenge->security_version, 'code' => $challenge->authenticator_secret ? null : Hash::make($code)], 300);
        $request->session()->regenerate();
        $request->session()->put('challenge_key', $key);

        return to_route('login', ['challenge' => 1]);
    }

    public function passkey(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $key = $verify($request->credential(), $request->verificationOptions());
        abort_unless(Passkeys::allowsLogin($request, $key), 403);
        $user = $key->user;
        if (! AccountSecurity::allowed($user, $request)) {
            AccountSecurity::log($user, $request, $user->suspended_at ? 'Suspended login blocked' : 'Address blocked', true);
            abort(403);
        }
        $request->session()->forget(['challenge_key', 'challenge_app']);
        if ($user->authenticator_secret || $user->login_code) {
            $result = $this->challenge($request, $user);
            abort_unless($request->session()->has('challenge_key'), 422);

            return response()->json(['next' => $result->getTargetUrl()]);
        }
        Auth::login($user);
        $request->session()->regenerate();
        AccountSecurity::start($user, $request);

        return response()->json(['next' => redirect()->intended(WorkspaceAccess::landing($request->user()))->getTargetUrl()]);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return to_route($request->session()->pull('verify_customer') ? 'customer.index' : 'dashboard')->with('status', 'Email verified.');
    }

    public function security(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (config('mail.default') !== 'smtp') {
            return back()->withErrors(['email' => 'Configure SMTP before enabling email security.']);
        }
        if (! $user->hasVerifiedEmail()) {
            if ($request->boolean('customer')) {
                $request->session()->put('verify_customer', true);
            }
            $user->sendEmailVerificationNotification();

            return back()->with('status', 'Check your inbox for a verification link.');
        }
        $request->validate(['current_password' => 'required|current_password', 'enable' => 'required|boolean']);
        abort_if($user->authenticator_secret, 403);
        DB::transaction(function () use ($user, $request): void {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_if((int) $locked->security_version !== (int) $user->security_version || ! $locked->hasVerifiedEmail(), 409);
            $locked->login_code = $request->boolean('enable');
            AccountSecurity::rotate($locked, $request);
            AccountSecurity::log($locked, $request, 'Email sign-in changed');
        });
        $user->refresh();

        return back()->with('status', 'Sign-in preference updated.');
    }

    public function email(Request $request): RedirectResponse
    {
        Password::sendResetLink($request->validate(['email' => ['required', 'email']]));

        return back()->with('status', 'If your account exists, check your email for a reset link.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
        ]);

        $status = Password::reset($credentials, function (User $user, string $password) use ($request): void {
            DB::transaction(function () use ($user, $request, $password): void {
                $user = User::lockForUpdate()->findOrFail($user->id);
                DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
                AccountSecurity::log($user, $request, 'Password reset');
                $user->forceFill(['security_version' => $user->security_version + 1, 'password' => $password, 'remember_token' => Str::random(60)])->save();
            });
            event(new PasswordReset($user->refresh()));
        });

        return $status === Password::PASSWORD_RESET
            ? to_route('login')->with('status', __($status))
            : back()->withErrors(['email' => 'This reset link is invalid or expired. Request another link.']);
    }

    public function logout(Request $request): RedirectResponse
    {
        DB::table('account_sessions')->where('user_id', $request->user()->id)->where('fingerprint', $request->session()->get('account_session.fingerprint'))->update(['revoked_at' => now()]);
        AccountSecurity::log($request->user(), $request, 'Signed out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
