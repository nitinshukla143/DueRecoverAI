<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_rfc6238_sha1_truncation_and_replay(): void
    {
        $user = new User;
        $user->authenticator_secret = base64_encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', AccountSecurity::setupKey($user->authenticator_secret));
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->travelTo(now()->setTimestamp($time));
            $this->assertTrue(AccountSecurity::consume($user, $code));
            $this->assertFalse(AccountSecurity::consume($user, $code));
        }
    }

    public function test_enrollment_challenge_and_single_use_recovery(): void
    {
        $user = User::factory()->create();
        $path = '/account/protection';
        $password = ['current_password' => 'password'];
        $this->actingAs($user)->post($path, $password + ['action' => 'begin'])->assertOk()->assertSee('private key');
        $secret = base64_encode('12345678901234567890');
        $this->travelTo(now()->setTimestamp(2000000000));
        $this->withSession(['enrollment' => [$user->id, 0, 2000000600, Crypt::encryptString($secret)]]);
        $this->post($path, $password + ['action' => 'confirm', 'factor' => '123'])->assertSessionHasErrors('factor');
        $result = $this->post($path, $password + ['action' => 'confirm', 'factor' => '279037'])->assertOk();
        $code = $result->viewData('codes')[0];
        $this->assertNotSame($secret, $user->fresh()->getRawOriginal('authenticator_secret'));
        $this->assertStringNotContainsString($code, $user->fresh()->getRawOriginal('recovery_codes'));
        $this->get($path)->assertDontSee($code);
        $this->post('/logout');
        $credentials = ['email' => $user->email, 'password' => 'password'];
        foreach (['279037', $code, $code] as $index => $factor) {
            $this->post('/login', $credentials)->assertSessionHas('challenge_app', true);
            $this->assertGuest();
            $this->post('/login', ['login_code' => $factor]);
            if ($index === 1) {
                $this->assertAuthenticatedAs($user);
                $this->assertCount(7, $user->fresh()->recovery_codes);
                $this->post('/logout');
            } else {
                $this->assertGuest();
            }
        }
    }

    public function test_network_lockout_guard_and_active_session_checks(): void
    {
        $user = User::factory()->create();
        $path = '/account/protection';
        $data = ['action' => 'ips', 'current_password' => 'password'];
        $this->actingAs($user)->get($path)->assertOk()->assertSee('This device');
        foreach (['192.0.2.3', '127.0.0.1/33'] as $invalid) {
            $this->post($path, $data + ['allowed_ips' => $invalid])->assertSessionHasErrors('allowed_ips');
        }
        $this->post($path, $data + ['allowed_ips' => '127.0.0.0/8, ::1'])->assertRedirect();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3'])->get($path)->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertDatabaseHas('account_events', ['event' => 'Address blocked', 'flagged' => true]);
    }

    public function test_session_ownership_and_revocation(): void
    {
        $user = User::factory()->create();
        $path = '/account/protection';
        $this->actingAs($user)->get($path);
        $current = session('account_session');
        $id = DB::table('account_sessions')->value('id');
        $data = ['action' => 'revoke', 'current_password' => 'password', 'device' => $id];
        $this->post($path, $data)->assertNotFound();
        $this->actingAs(User::factory()->create())->post($path, $data)->assertNotFound();
        $this->actingAs($user)->get($path);
        $this->post($path, $data)->assertRedirect();
        $this->withSession(['account_session' => $current])->get($path)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_repeated_failures_and_retention(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->assertDatabaseHas('account_events', ['event' => 'Sign-in failed', 'flagged' => true]);
        $this->travel(91)->days();
        $this->artisan('security:prune')->assertSuccessful();
        $this->assertDatabaseCount('account_events', 0);
    }
}
