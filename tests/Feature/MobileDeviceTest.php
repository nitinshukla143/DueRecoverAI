<?php

namespace Tests\Feature;

use App\Jobs\SendMobileAlert;
use App\Models\User;
use App\Services\MobileAlerts;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\VAPID;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class MobileDeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_passkey_options_require_verification_and_cannot_log_in_without_a_credential(): void
    {
        $this->postJson('/login/passkey/options')->assertOk()->assertJsonPath('options.userVerification', 'required');
        $this->postJson('/login/passkey', ['credential' => []])->assertUnprocessable();
        $this->assertGuest();
        $this->postJson('/account/passkeys/options')->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/account/passkeys/options', ['current_password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/account/passkeys', [])->assertForbidden();
        $this->postJson('/account/passkeys/options', ['current_password' => 'password'])->assertOk()->assertJsonPath('options.authenticatorSelection.userVerification', 'required');
        $this->travel(3)->minutes();
        $this->postJson('/account/passkeys', [])->assertForbidden();
    }

    public function test_authenticator_is_required_to_start_passkey_enrollment(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['authenticator_secret' => base64_encode(random_bytes(20))])->save();
        $this->actingAs($user)->postJson('/account/passkeys/options', ['current_password' => 'password'])->assertForbidden();
        $this->assertDatabaseCount('passkeys', 0);
    }

    public function test_passkey_removal_requires_ownership(): void
    {
        $owner = User::factory()->create();
        $id = DB::table('passkeys')->insertGetId(['user_id' => $owner->id, 'name' => 'Device', 'credential_id' => 'demo', 'credential' => '{}']);
        $this->actingAs(User::factory()->create())->deleteJson("/account/passkeys/$id", ['current_password' => 'password'])->assertForbidden();
        $this->assertDatabaseCount('passkeys', 1);
        $this->actingAs($owner)->deleteJson("/account/passkeys/$id", ['current_password' => 'password'])->assertSuccessful();
        $this->assertDatabaseCount('passkeys', 0);
    }

    public function test_transport_encrypts_payload_and_detects_expired_subscriptions(): void
    {
        $vapid = VAPID::createVapidKeys();
        $receiver = VAPID::createVapidKeys();
        config(['services.push.public' => $vapid['publicKey'], 'services.push.private' => $vapid['privateKey'], 'services.push.subject' => 'mailto:admin@example.test']);
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/example', 'keys' => ['p256dh' => $receiver['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]];
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
            $this->assertStringStartsWith('vapid ', $request->getHeaderLine('Authorization'));
            $this->assertStringNotContainsString('paid', (string) $request->getBody());

            return new Response(410);
        });
        $this->assertSame(410, (new MobileAlerts($transport))->send($subscription, true, false));
    }

    public function test_push_binding_rejects_untrusted_endpoints_and_stops_on_logout(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en']);
        $workspace = DB::table('workspaces')->value('id');
        $keys = VAPID::createVapidKeys();
        config(['services.push.public' => $keys['publicKey'], 'services.push.private' => $keys['privateKey'], 'services.push.subject' => 'mailto:admin@example.test']);
        $subscription = ['endpoint' => 'https://fcm.googleapis.com.evil.test/send/1', 'keys' => ['auth' => str_repeat('a', 22), 'p256dh' => $keys['publicKey']]];
        $this->postJson('/dashboard/push', compact('workspace', 'subscription'))->assertUnprocessable();
        $subscription['endpoint'] = 'https://fcm.googleapis.com/fcm/send/demo';
        $this->postJson('/dashboard/push', ['workspace' => 999, 'subscription' => $subscription])->assertConflict();
        $this->postJson('/dashboard/push', compact('workspace', 'subscription'))->assertNoContent();
        $this->assertStringNotContainsString('googleapis', DB::table('mobile_subscriptions')->value('subscription'));
        $service = $this->mock(MobileAlerts::class);
        $service->shouldReceive('send')->once()->with($subscription, true, true)->andReturn(200);
        $job = new SendMobileAlert($workspace);
        $job->handle($service);
        $this->post('/invoices', ['number' => 'D1', 'new_name' => 'Buyer', 'new_email' => 'buyer@example.test', 'currency' => 'USD', 'amount' => '100', 'issued_on' => '2025-01-01', 'due_on' => '2025-02-01', 'description' => 'Service'])->assertSessionHasNoErrors();
        $invoice = DB::table('workspace_invoices')->value('id');
        $this->post("/invoices/$invoice/payments", ['paid_on' => '2025-01-02', 'amount' => '5', 'reference' => 'R1'])->assertSessionHasNoErrors();
        $job->handle($service);
        $job->handle($service);
        $this->assertDatabaseHas('mobile_subscriptions', ['late' => 1, 'last_receipt' => DB::table('workspace_payments')->where('invoice_id', $invoice)->value('id')]);
        $this->post('/logout');
        $this->assertFalse(MobileAlerts::active()->exists());
    }
}
