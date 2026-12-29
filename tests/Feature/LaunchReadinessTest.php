<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LaunchReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_catalog_uses_configured_prices_and_hides_secrets(): void
    {
        config(['billing.stripe.secret' => 'private-sample', 'billing.stripe.webhook' => 'private-hook', 'billing.stripe.prices.starter' => 'price_123', 'billing.plans.starter.usd' => 17]);
        $this->withoutVite()->get('/plans')->assertOk()->assertSee('$17')->assertSee('Start on Free')->assertDontSee('private-sample')->assertDontSee('private-hook')->assertDontSee('price_123')->assertHeader('X-Frame-Options', 'DENY');
        Http::assertNothingSent();
    }

    public function test_only_reviewed_application_endpoints_are_public(): void
    {
        $public = [
            'GET' => ['/', 'plans', 'features', 'demo', 'demo/video', 'help', 'contact', 'privacy', 'terms', 'login', 'register', 'forgot-password', 'reset-password/{token}', 'payment-return', 'client/{token}', 'pay/{token}', 'pay/{token}/pdf', 'pay/{token}/receipts/{receipt}', 'webhooks/inbox/whatsapp'],
            'POST' => ['login/passkey/options', 'login/passkey', 'login', 'register', 'forgot-password', 'reset-password', 'pay/{token}/checkout', 'pay/{token}/mandate', 'pay/{token}/plan', 'pay/{token}/reply', 'pay/{token}/unsubscribe', 'webhooks/agency/{provider}', 'webhooks/bank/truelayer', 'webhooks/billing/{provider}', 'webhooks/inbox/email', 'webhooks/inbox/whatsapp', 'webhooks/invoices/{provider}', 'webhooks/voice/{call}/{step}'],
        ];
        foreach (Route::getRoutes() as $route) {
            if (in_array($route->uri(), ['up', 'storage/{path}', '_boost/browser-logs'], true)) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (in_array($route->uri(), $public[$method] ?? [], true)) {
                    continue;
                }
                foreach (['web', 'auth', 'auth.session'] as $middleware) {
                    $this->assertContains($middleware, $route->middleware(), $method.' '.$route->uri());
                }
            }
        }
    }

    public function test_owner_pages_require_login_and_render_in_fictional_workspace(): void
    {
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $pages = ['dashboard', 'command', 'analytics', 'customers', 'invoices', 'imports', 'review', 'negotiations', 'intelligence', 'recovery', 'inbox', 'communications', 'voice', 'workflows', 'cfo', 'copilot', 'cash.plan', 'scenarios', 'bank', 'feeds', 'accounting', 'team', 'billing', 'regional', 'agency'];
        foreach ($pages as $page) {
            $this->get(route($page))->assertRedirectToRoute('login');
        }
        $this->actingAs(User::firstOrFail());
        foreach ($pages as $page) {
            $this->get(route($page))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Skip to content');
        }
        $this->get('/admin')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_launch_inventory_is_offline_by_default_and_rejects_test_credentials(): void
    {
        config(['app.url' => 'https://example.test/unsafe?query=1', 'billing.stripe.secret' => 'sk_test_123']);
        $this->artisan('app:launch-check --provider=stripe')->expectsOutput('FAIL HTTPS application URL')->expectsOutput('FAIL stripe live key format')->expectsOutput('Provider requests skipped. Configuration checks only.')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_opt_in_metadata_requests_are_read_only_and_reject_test_prices(): void
    {
        config(['billing.stripe.secret' => 'sk_live_fixture', 'billing.stripe.webhook' => 'fixture', 'billing.stripe.prices' => ['starter' => 'price_ABC'], 'services.openai.key' => 'fixture', 'services.openai.model' => 'example-model']);
        Http::fake(['api.stripe.com/v1/prices/price_ABC' => Http::response(['active' => true, 'livemode' => false, 'currency' => 'usd', 'id' => 'price_ABC', 'unit_amount' => 900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]), 'api.openai.com/v1/models/example-model' => Http::response(['id' => 'example-model'])]);
        $this->artisan('app:launch-check --provider=stripe --ai --verify')->expectsOutput('FAIL stripe starter verified price')->expectsOutput('PASS OpenAI model metadata')->assertFailed();
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
        $this->assertDatabaseCount('workspace_subscriptions', 0);
    }

    public function test_razorpay_plan_metadata_matches_local_catalog(): void
    {
        config(['billing.razorpay.key' => 'rzp_live_fixture', 'billing.razorpay.secret' => 'fixture', 'billing.razorpay.webhook' => 'fixture', 'billing.razorpay.prices' => ['starter' => 'plan_ABC']]);
        Http::fake(['api.razorpay.com/v1/plans/plan_ABC' => Http::response(['id' => 'plan_ABC', 'period' => 'monthly', 'interval' => 1, 'item' => ['amount' => 79900, 'currency' => 'INR']])]);
        $this->artisan('app:launch-check --provider=razorpay --verify')->expectsOutput('PASS razorpay starter verified price')->assertFailed();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('workspace_subscriptions', 0);
    }
}
