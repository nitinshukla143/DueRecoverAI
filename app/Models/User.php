<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'authenticator_secret', 'recovery_codes', 'authenticator_counter', 'allowed_ips', 'security_version', 'platform_admin', 'suspended_at'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use PasskeyAuthenticatable;

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                $user->remember_token = null;
                $user->login_code = false;
            }
        });
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'trial_ends_at' => 'datetime', 'login_code' => 'boolean',
            'password' => 'hashed',
            'authenticator_secret' => 'encrypted',
            'allowed_ips' => 'array',
            'recovery_codes' => 'array',
        ];
    }
}
