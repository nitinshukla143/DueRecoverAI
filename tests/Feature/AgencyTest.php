<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Agency;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgencyTest extends TestCase
{
    use RefreshDatabase;

    private int $primary;

    private int $customer;

    private const Business = ['name' => 'Second Studio', 'currency' => 'EUR', 'timezone' => 'Europe/Paris', 'locale' => 'en'];

    private const Brand = ['brand_name' => 'Cove Finance', 'brand_color' => '#136b60', 'brand_email' => 'help@example.test', 'agency_reference' => 'Private account lead', 'agency_fee' => '325.50'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->primary = DB::table('workspaces')->value('id');
        $this->customer = DB::table('workspace_customers')->where('name', 'Juniper Books')->value('id');
        config(['billing.domains' => '']);
    }

    private function issue(?int $customer = null): string
    {
        $scope = $customer ? ['scope' => 'customer', 'customer' => $customer] : ['scope' => 'business'];
        $this->post('/agency/links', $scope + ['days' => 7])->assertSessionHasNoErrors()->assertSessionHas('client_url_'.$this->primary);

        return session('client_url_'.$this->primary);
    }

    private function subscribe(string $plan = 'reseller'): void
    {
        DB::table('workspace_subscriptions')->insert(['workspace_id' => $this->primary, 'reference' => fake()->uuid(), 'provider' => 'stripe', 'plan' => $plan, 'status' => 'active', 'expires_at' => now()->addHour(), 'paid_until' => now()->addDays(2), 'price_id' => 'test']);
    }

    public function test_switch_changes_scope_rotates_token_and_enforces_capacity(): void
    {
        $this->get('/agency')->assertOk()->assertSee('Business portfolio');
        $csrf = session()->token();
        $this->post('/agency/businesses', self::Business)->assertRedirectToRoute('dashboard');
        $this->assertNotSame($csrf, session()->token());
        $this->get('/dashboard')->assertSee('Second Studio')->assertDontSee('DR-105');
        $this->get('/customers')->assertDontSee('Juniper Books');
        $this->get('/agency?customer='.$this->customer)->assertNotFound();
        $this->post('/agency/links', ['scope' => 'customer', 'customer' => $this->customer, 'days' => 1])->assertNotFound();
        $this->post('/agency/businesses', ['name' => 'Third'] + self::Business)->assertSessionHasErrors('plan');
        $this->post('/agency/switch/'.$this->primary)->assertRedirectToRoute('dashboard');
        $this->get('/customers')->assertSee('Juniper Books');
        $this->assertDatabaseHas('workspaces', ['name' => 'Second Studio', 'private_ai' => true, 'strict_email' => true]);
    }

    public function test_foreign_owner_cannot_switch_revoke_or_edit(): void
    {
        $url = $this->issue();
        $id = DB::table('client_portals')->value('id');
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', self::Business)->assertSessionHasNoErrors();
        $this->post('/agency/switch/'.$this->primary)->assertNotFound();
        $this->delete("/agency/links/$id")->assertNotFound();
        $this->withSession(['active_workspace' => $this->primary])->put('/agency/settings', self::Brand)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspaces', ['id' => $this->primary, 'brand_name' => null]);
        $this->get($url)->assertOk()->assertDontSee('Cove Finance');
    }

    public function test_branding_and_client_scope_are_separate_from_internal_fees_and_payments(): void
    {
        $this->put('/agency/settings', self::Brand)->assertSessionHasNoErrors();
        $this->get('/agency')->assertOk()->assertSee('USD 325.50');
        $business = $this->issue();
        $personal = $this->issue($this->customer);
        $invoice = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
        $this->post("/invoices/$invoice/portal")->assertSessionHasNoErrors();
        $payment = session('portal_link_'.$invoice);
        auth()->logout();
        $this->flushSession();
        $this->get($business)->assertOk()->assertSee('Cove Finance')->assertSee('6,600.00')->assertDontSee('Juniper Books')->assertDontSee('DR-105')->assertDontSee('Private account lead')->assertDontSee('325.50');
        $this->get($personal)->assertOk()->assertSee('Juniper Books')->assertSee('DR-105')->assertSee('2,400.00')->assertDontSee('DR-107')->assertDontSee('accounts0@example.test')->assertDontSee('DueRecover');
        $this->get($payment)->assertOk()->assertSee('Cove Finance')->assertSee('help@example.test');
    }

    public function test_replacement_revoke_and_expiry_invalidate_bearer_access(): void
    {
        $first = $this->issue();
        $next = $this->issue();
        $this->get($first)->assertNotFound();
        $this->get($next)->assertOk();
        $this->assertNotSame(basename($next), DB::table('client_portals')->value('token_hash'));
        $this->delete('/agency/links/'.DB::table('client_portals')->value('id'))->assertRedirectToRoute('agency');
        $this->get($next)->assertNotFound();
        $link = $this->issue($this->customer);
        $this->travel(8)->days();
        $this->get($link)->assertNotFound();
    }

    public function test_custom_host_needs_dedicated_https_mapping_and_active_plan(): void
    {
        $domain = 'clients.example.test';
        $this->put('/agency/settings', self::Brand + ['portal_domain' => 'https://invalid.test/path'])->assertSessionHasErrors('portal_domain');
        $this->put('/agency/settings', self::Brand + ['portal_domain' => $domain])->assertSessionHasNoErrors();
        $this->post('/agency/links', ['scope' => 'business', 'days' => 7])->assertSessionHasErrors('portal_domain');
        $this->subscribe();
        config(['billing.domains' => "$domain:999"]);
        $this->post('/agency/links', ['scope' => 'business', 'days' => 7])->assertSessionHasErrors('portal_domain');
        config(['billing.domains' => "$domain:$this->primary"]);
        $link = $this->issue();
        $this->assertStringStartsWith("https://$domain/client/", $link);
        $this->get($link)->assertOk()->assertSee('Cove Finance');
        $this->get(str_replace('https:', 'http:', $link))->assertNotFound();
        $this->get("https://$domain/login")->assertNotFound();
        $this->get(rtrim(config('app.url'), '/').parse_url($link, PHP_URL_PATH))->assertNotFound();
        $this->travel(3)->days();
        $this->get($link)->assertNotFound();
    }

    public function test_subscription_grants_children_quotas_and_preserves_access_on_expiry(): void
    {
        $this->subscribe('enterprise');
        $this->get('/agency')->assertSee('1 / 50');
        $this->post('/agency/businesses', self::Business)->assertSessionHasNoErrors();
        $this->post('/agency/businesses', ['name' => 'Third Studio'] + self::Business)->assertSessionHasNoErrors();
        $this->get('/billing')->assertSee('Included in the primary workspace subscription')->assertViewHas('plan', 'enterprise');
        $this->post('/billing/checkout', ['provider' => 'stripe', 'plan' => 'reseller'])->assertSessionHasErrors('billing');
        $this->travel(3)->days();
        $this->get('/dashboard')->assertSee('Third Studio');
        $this->get('/billing')->assertViewHas('plan', 'free');
        $this->post('/agency/businesses', ['name' => 'Fourth Studio'] + self::Business)->assertSessionHasErrors('plan');
    }

    public function test_reseller_checkout_pending_does_not_unlock_capacity(): void
    {
        config(['billing.stripe.secret' => 'test', 'billing.stripe.webhook' => 'test', 'billing.stripe.prices.reseller' => 'price_test']);
        Http::fake([
            'api.stripe.com/v1/prices/price_test' => Http::response(['id' => 'price_test', 'active' => true, 'currency' => 'usd', 'unit_amount' => 14900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/test']),
        ]);
        $this->post('/billing/checkout', ['provider' => 'stripe', 'plan' => 'reseller'])->assertRedirect('https://checkout.stripe.com/c/pay/test');
        $this->assertDatabaseHas('workspace_subscriptions', ['plan' => 'reseller', 'status' => 'pending']);
        $this->assertSame(2, Agency::portfolio(auth()->id())['limit']);
    }

    public function test_verified_enterprise_razorpay_payment_unlocks_capacity_once(): void
    {
        config(['billing.razorpay.key' => 'test', 'billing.razorpay.secret' => 'test', 'billing.razorpay.webhook' => 'fixture', 'billing.razorpay.prices.enterprise' => 'plan_enterprise']);
        Http::fake([
            'api.razorpay.com/v1/plans/plan_enterprise' => Http::response(['id' => 'plan_enterprise', 'period' => 'monthly', 'interval' => 1, 'item' => ['currency' => 'INR', 'amount' => 3299900]]),
            'api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_enterprise', 'short_url' => 'https://rzp.io/rzp/demo']),
        ]);
        $this->post('/billing/checkout', ['provider' => 'razorpay', 'plan' => 'enterprise'])->assertRedirect('https://rzp.io/rzp/demo');
        $this->assertSame(2, Agency::portfolio(auth()->id())['limit']);
        $body = json_encode(['event' => 'subscription.charged', 'created_at' => now()->timestamp, 'payload' => [
            'subscription' => ['entity' => ['id' => 'sub_enterprise', 'plan_id' => 'plan_enterprise', 'current_end' => now()->addMonth()->timestamp]],
            'payment' => ['entity' => ['id' => 'pay_enterprise', 'currency' => 'INR', 'amount' => 3299900, 'status' => 'captured']],
        ]], JSON_THROW_ON_ERROR);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'fixture')];
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/webhooks/billing/razorpay', [], [], [], $headers, $body)->assertNoContent();
        }
        $this->assertDatabaseCount('workspace_billing_events', 1);
        $this->assertSame(50, Agency::portfolio(auth()->id())['limit']);
    }

    public function test_domain_changes_revoke_links_and_customer_edits_remove_only_personal_access(): void
    {
        $business = $this->issue();
        $personal = $this->issue($this->customer);
        $this->put('/customers/'.$this->customer, ['name' => 'New Contact', 'email' => 'new@example.test'])->assertSessionHasNoErrors();
        $this->get($personal)->assertNotFound();
        $this->get($business)->assertOk();
        $this->put('/agency/settings', self::Brand + ['portal_domain' => 'clients.example.test'])->assertSessionHasNoErrors();
        $this->get($business)->assertNotFound();
        $this->assertDatabaseCount('client_portals', 0);
    }
}
