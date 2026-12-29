<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Affiliates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AffiliateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $partner;

    private object $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create();
        $this->partner = User::factory()->create();
        config(['billing.admins' => [(string) $this->admin->id]]);
        $this->actingAs($this->partner)->post('/onboarding', ['name' => 'Partners', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC']);
        $this->post('/affiliates/apply', ['confirm' => 1])->assertSessionHasNoErrors();
        $this->account = DB::table('affiliates')->first();
        $this->actingAs($this->admin)->post('/admin/affiliates/'.$this->account->id, ['status' => 'active', 'rate' => 1250])->assertSessionHasNoErrors();
        $this->post('/logout');
    }

    private function signup(): User
    {
        $this->post('/register', ['name' => 'Example', 'email' => 'buyer@example.test', 'password' => 'example-secret', 'password_confirmation' => 'example-secret', 'referral' => $this->account->code])->assertRedirectToRoute('onboarding');

        return User::where('email', 'buyer@example.test')->firstOrFail();
    }

    public function test_active_link_counts_once_and_keeps_the_signup_rate(): void
    {
        $url = route('register', ['ref' => $this->account->code]);
        $this->get($url)->assertOk()->assertSee('affiliate may earn');
        $this->get($url)->assertOk();
        $this->signup();
        $this->assertDatabaseHas('affiliates', ['visits' => 1]);
        $this->post('/logout');
        $this->actingAs($this->admin)->post('/admin/affiliates/'.$this->account->id, ['status' => 'active', 'rate' => 900]);
        $this->assertDatabaseHas('affiliate_referrals', ['rate_bps' => 1250]);
        $this->get('/admin/affiliates')->assertOk()->assertSee('Applications and rates');
        $this->actingAs($this->partner)->get('/affiliates')->assertOk()->assertSee('9%')->assertDontSee('buyer@example.test');
        $this->get('/admin/affiliates')->assertForbidden();
        config(['billing.admins' => [(string) $this->partner->id]]);
        $this->post('/admin/affiliates/'.$this->account->id, ['status' => 'active', 'rate' => 9999])->assertForbidden();
    }

    public function test_raw_code_without_link_does_not_create_financial_attribution(): void
    {
        $this->signup();
        $this->assertDatabaseCount('affiliate_referrals', 0);
    }

    public function test_expired_link_is_ignored(): void
    {
        $this->get(route('register', ['ref' => $this->account->code]));
        $this->travel(8)->days();
        $this->signup();
        $this->assertDatabaseCount('affiliate_referrals', 0);
    }

    public function test_payout_requires_verified_accounts_hold_approval_and_proof(): void
    {
        $this->get(route('register', ['ref' => $this->account->code]));
        $buyer = $this->signup();
        $id = DB::table('affiliate_referrals')->value('id');
        $this->post('/onboarding', ['name' => 'Buyer', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC']);
        $workspace = DB::table('workspaces')->where('owner_id', $buyer->id)->value('id');
        $subscription = DB::table('workspace_subscriptions')->insertGetId(['workspace_id' => $workspace, 'provider' => 'stripe', 'reference' => fake()->uuid(), 'plan' => 'starter', 'price_id' => 'price_demo', 'expires_at' => now()]);
        $event = DB::table('workspace_billing_events')->insertGetId(['subscription_id' => $subscription, 'event_id' => 'evt_demo', 'provider' => 'stripe', 'payment_id' => 'in_demo', 'type' => 'paid', 'currency' => 'USD', 'amount' => 900, 'occurred_at' => now()]);
        DB::transaction(fn () => Affiliates::convert($workspace, $event, 'USD', 900));
        $request = "/affiliates/$id/request";
        $action = "/admin/commissions/$id";
        $this->post($request)->assertNotFound();
        $this->post('/logout');
        $this->actingAs($this->partner)->post($request)->assertSessionHasErrors('payout');
        $this->travel(31)->days();
        $this->post($request)->assertSessionHasErrors('payout');
        $buyer->markEmailAsVerified();
        $this->get('/affiliates')->assertOk()->assertSee('Request payout')->assertDontSee('in_demo');
        $this->post($request)->assertSessionHasNoErrors();
        $this->post($request)->assertSessionHasErrors('payout');
        $approve = ['action' => 'approved', 'confirm' => 1];
        $paid = ['action' => 'paid', 'confirm' => 1, 'proof' => 'demo-transfer'];
        $this->post($action, $approve)->assertForbidden();
        $this->actingAs($this->admin)->post($action, $paid)->assertSessionHasErrors('payout');
        $this->post('/admin/affiliates/'.$this->account->id, ['status' => 'suspended']);
        $this->post($action, $approve)->assertSessionHasErrors('payout');
        $this->post('/admin/affiliates/'.$this->account->id, ['status' => 'active', 'rate' => 1000]);
        $this->get('/admin/affiliates')->assertOk()->assertSee('in_demo');
        $this->post($action, $approve)->assertSessionHasNoErrors();
        $this->post($action, ['action' => 'paid', 'confirm' => 1])->assertSessionHasErrors('proof');
        $this->post($action, $paid)->assertSessionHasNoErrors();
        $this->post($action, $paid)->assertSessionHasErrors('proof');
        $this->assertDatabaseHas('affiliate_actions', ['action' => 'paid', 'actor_id' => $this->admin->id]);
        $this->assertDatabaseHas('affiliate_referrals', ['status' => 'paid', 'transfer_reference' => 'demo-transfer']);
    }
}
