<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountFlowTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'locale' => 'en-IN'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_signup_and_onboarding_are_required_and_repeat_safe(): void
    {
        $this->get('/dashboard')->assertRedirectToRoute('login');
        $this->get('/onboarding')->assertRedirectToRoute('login');
        $this->post('/register', [
            'name' => 'Pilot', 'email' => 'pilot@example.test',
            'password' => 'example-secret', 'password_confirmation' => 'example-secret',
        ])->assertRedirectToRoute('onboarding');
        $this->assertAuthenticated();
        $this->get('/dashboard')->assertRedirectToRoute('onboarding');
        $this->get('/onboarding')->assertOk();
        $this->post('/onboarding', ['name' => '', 'locale' => 'xx', 'timezone' => 'Wrong', 'currency' => 'XYZ'])
            ->assertSessionHasErrors(['name', 'locale', 'timezone', 'currency']);
        $this->post('/onboarding', self::BUSINESS + ['owner_id' => 999])->assertRedirectToRoute('dashboard');
        $this->post('/onboarding', self::BUSINESS)->assertRedirectToRoute('dashboard');
        $this->assertDatabaseCount('workspaces', 1);
        $this->assertDatabaseHas('workspaces', self::BUSINESS + ['owner_id' => auth()->id()]);
        $this->get('/onboarding')->assertRedirectToRoute('dashboard');
        $this->get('/dashboard')->assertSee('Studio')->assertDontSee('Northstar Studio');
        $this->get('/dashboard?sample=1')->assertSee('Fictional invoices')->assertSee('Northstar Studio');
    }

    public function test_other_owners_cannot_read_or_change_workspace_settings(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/onboarding', self::BUSINESS);
        $url = '/workspaces/'.DB::table('workspaces')->value('id');
        $this->get($url.'/edit')->assertSee('Studio');
        $this->put($url, ['name' => 'Private business'] + self::BUSINESS)->assertRedirectToRoute('dashboard');
        $this->actingAs(User::factory()->create());
        $this->get($url.'/edit')->assertNotFound();
        $this->put($url, self::BUSINESS)->assertNotFound();
        $this->get('/dashboard')->assertRedirectToRoute('onboarding');
        $this->assertDatabaseHas('workspaces', ['owner_id' => $owner->id, 'name' => 'Private business']);
    }

    public function test_sign_in_rejects_incorrect_password_and_logout_protects_dashboard(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'bad'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirectToRoute('home');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirectToRoute('login');
    }

    public function test_registration_rejects_passwords_exceeding_the_bcrypt_byte_limit(): void
    {
        $password = str_repeat('€', 25);
        $this->post('/register', [
            'name' => 'Pilot', 'email' => 'pilot@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_password_reset_requires_a_single_use_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);
        $notice = Notification::sent($user, ResetPassword::class)->first();
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/', $notice->toMail($user)->actionUrl);
        $this->get($notice->toMail($user)->actionUrl)->assertSee($notice->token);
        $data = ['email' => $user->email, 'token' => $notice->token, 'password' => 'new-example-secret', 'password_confirmation' => 'new-example-secret'];
        $this->post('/reset-password', $data)->assertRedirectToRoute('login');
        $this->assertTrue(Hash::check($data['password'], $user->refresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
    }
}
