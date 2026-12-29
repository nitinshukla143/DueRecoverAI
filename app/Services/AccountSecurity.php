<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

class AccountSecurity
{
    public static function allowed(User $user, Request $request): bool
    {
        return ! $user->suspended_at && (! $user->allowed_ips || IpUtils::checkIp((string) $request->ip(), $user->allowed_ips));
    }

    public static function addresses(string $input, Request $request): array
    {
        $addresses = array_values(array_unique(preg_split('/[\s,]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY)));
        foreach ($addresses as $range) {
            [$ip,$bits] = array_pad(explode('/', $range, 2), 2, null);
            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits < 1 || (int) $bits > (str_contains($ip, ':') ? 128 : 32)))) {
                throw ValidationException::withMessages(['allowed_ips' => 'Enter valid IPv4 or IPv6 addresses or CIDR networks.']);
            }
        }
        if (count($addresses) > 20 || ($addresses && ! IpUtils::checkIp((string) $request->ip(), $addresses))) {
            throw ValidationException::withMessages(['allowed_ips' => 'Use at most 20 entries and include your current address.']);
        }

        return $addresses;
    }

    private static function details(Request $request): array
    {
        return ['address' => $request->ip() ?? 'unknown', 'agent' => mb_substr(mb_scrub($request->userAgent() ?? 'Unknown browser'), 0, 240)];
    }

    public static function log(User $user, Request $request, string $event, bool $flagged = false): void
    {
        DB::table('account_events')->insert(self::details($request) + ['user_id' => $user->id, 'event' => $event, 'flagged' => $flagged, 'created_at' => now()]);
    }

    public static function failed(User $user, Request $request): void
    {
        $prior = DB::table('account_events')->where('user_id', $user->id)->where('event', 'Sign-in failed')->where('created_at', '>=', now()->subMinutes(15))->count();
        self::log($user, $request, 'Sign-in failed', $prior >= 2);
    }

    public static function start(User $user, Request $request, bool $login = true): void
    {
        $details = self::details($request);
        if ($login) {
            $previous = DB::table('account_events')->where('user_id', $user->id)->where('event', 'Signed in')->where('created_at', '>=', now()->subDays(90));
            $unfamiliar = (clone $previous)->exists() && ! $previous->where($details)->exists();
            self::log($user, $request, 'Signed in', $unfamiliar);
            if ($unfamiliar) {
                $request->session()->flash('security_alert', 'New sign-in address or browser detected. Review your account security.');
            }
        }
        $fingerprint = hash('sha256', Str::random(64));
        DB::table('account_sessions')->insert($details + ['user_id' => $user->id, 'fingerprint' => $fingerprint, 'last_seen' => now()]);
        $request->session()->put('account_session', ['user' => $user->id, 'fingerprint' => $fingerprint, 'version' => (int) $user->security_version]);
    }

    /** RFC 6238, 160-bit key displayed as unpadded Base32. */
    public static function setupKey(string $secret): string
    {
        $bits = '';
        foreach (str_split(base64_decode($secret, true)) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }
        $key = '';
        foreach (str_split($bits, 5) as $chunk) {
            $key .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec($chunk)];
        }

        return $key;
    }

    /** Caller holds a row lock and saves the consumed counter or recovery hash. */
    public static function consume(User $user, string $factor): bool
    {
        if (! $user->authenticator_secret) {
            return false;
        }
        if (preg_match('/^[0-9]{6}$/D', $factor)) {
            $step = intdiv(now()->timestamp, 30);
            for ($counter = $step - 1; $counter <= $step + 1; $counter++) {
                if ($counter <= (int) $user->authenticator_counter) {
                    continue;
                }
                $mac = hash_hmac('sha1', pack('N2', 0, $counter), base64_decode($user->authenticator_secret, true), true);
                $offset = ord($mac[19]) & 15;
                $value = unpack('N', $mac, $offset)[1] & 0x7FFFFFFF;
                if (hash_equals(sprintf('%06d', $value % 1000000), $factor)) {
                    $user->authenticator_counter = $counter;

                    return true;
                }
            }
        }
        $codes = $user->recovery_codes ?? [];
        foreach ($codes as $index => $hash) {
            if (hash_equals($hash, hash('sha256', $factor))) {
                unset($codes[$index]);
                $user->recovery_codes = array_values($codes);

                return true;
            }
        }

        return false;
    }

    public static function rotate(User $user, Request $request): void
    {
        $user->forceFill(['remember_token' => Str::random(60), 'security_version' => $user->security_version + 1])->save();
        DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $request->session()->regenerate(true);
        self::start($user, $request, false);
    }
}
