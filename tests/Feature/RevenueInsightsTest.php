<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RevenueInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RevenueInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 11, 20)->startOfDay());
        $this->admin = User::factory()->create();
        config(['billing.admins' => [(string) $this->admin->id]]);
    }

    private function workspace(?int $trialEnd = null): int
    {
        $user = User::factory()->create(['trial_ends_at' => $trialEnd === null ? null : now()->addDays($trialEnd)]);

        return DB::table('workspaces')->insertGetId(['owner_id' => $user->id, 'name' => 'Example', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function subscription(int $workspace, int $start, int $end, array $fields = []): int
    {
        $id = DB::table('workspace_subscriptions')->insertGetId($fields + ['workspace_id' => $workspace, 'reference' => (string) Str::uuid(), 'provider' => 'stripe', 'plan' => 'starter', 'price_id' => 'price_test', 'status' => 'active', 'paid_until' => now()->addDays($end), 'expires_at' => now()->addHour(), 'created_at' => now()->addDays($start), 'updated_at' => now()]);
        $this->event($id, 'paid', $start);

        return $id;
    }

    private function event(int $subscription, string $type, int $day): void
    {
        $row = DB::table('workspace_subscriptions')->find($subscription);
        $currency = $row->provider === 'stripe' ? 'USD' : 'INR';
        $amount = config('billing.plans.'.$row->plan.'.'.strtolower($currency)) * 100 * ($row->cycle === 'annual' ? 12 : 1);
        DB::table('workspace_billing_events')->insert(['subscription_id' => $subscription, 'provider' => $row->provider, 'event_id' => (string) Str::uuid(), 'type' => $type, 'amount' => $type === 'paid' ? $amount : null, 'currency' => $type === 'paid' ? $currency : null, 'occurred_at' => now()->addDays($day), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_revenue_is_private_and_empty_cohorts_do_not_show_fake_rates(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('No eligible cohort yet')->assertSee('No renewals to review');
    }

    public function test_annual_normalization_scheduled_changes_and_risk_are_separated_by_currency(): void
    {
        $year = $this->subscription($this->workspace(), -355, 10, ['provider' => 'razorpay', 'cycle' => 'annual']);
        $this->event($year, 'failed', -1);
        $this->subscription($this->workspace(), -19, 11, ['change_state' => 'scheduled', 'next_plan' => 'professional']);
        $this->subscription($this->workspace(), -12, 18, ['cancel_requested' => true]);
        $this->subscription($this->workspace(), -14, 16, ['change_state' => 'unconfirmed', 'next_plan' => 'professional']);
        $this->subscription($this->workspace(), -2, 363, ['cycle' => 'annual']);
        $report = $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Payment failed')->assertSee('Plan change')->assertSee('Ending')->viewData('retention');
        $this->assertSame(4, $report['watchCount']);
        $this->assertSame(2700, $report['currencies']['USD']['mrr']);
        $this->assertSame(2900, $report['currencies']['USD']['renewals']);
        $this->assertSame(1800, $report['currencies']['USD']['exposed']);
        $this->assertSame(79900, $report['currencies']['INR']['mrr']);
        $this->assertSame(958800, $report['currencies']['INR']['arr']);
        $this->assertSame(958800, $report['currencies']['INR']['renewals']);
        $this->assertSame(79900, $report['currencies']['INR']['exposed']);
    }

    public function test_churn_counts_workspaces_once_and_reactivation_preserves_retention(): void
    {
        $home = $this->workspace();
        $this->subscription($home, -42, -12, ['status' => 'ended']);
        $active = $this->subscription($home, -6, 24);
        $this->event($active, 'failed', -4);
        $this->event($active, 'paid', -2);
        $this->subscription($this->workspace(), -39, -9, ['status' => 'completed']);
        $this->subscription($this->workspace(), -8, 22);
        $report = app(RevenueInsights::class)->report();
        $this->assertSame(['joined' => 2, 'retained' => 1], $report['cohorts']['2026-10']);
        $this->assertSame(['joined' => 1, 'retained' => 1], $report['cohorts']['2026-11']);
        $this->assertSame(2, $report['opening']);
        $this->assertSame(1, $report['lost']);
        $this->assertSame(1500, $report['currencies']['USD']['ltv']);
        $this->assertSame(0, $report['currencies']['USD']['exposed']);
    }

    public function test_forecast_learns_from_opening_workspaces_and_separates_providers(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->subscription($this->workspace(), -65, $i < 2 ? -1 : 12, $i < 2 ? ['status' => 'ended'] : []);
        }
        $this->subscription($this->workspace(), -2, 360, ['cycle' => 'annual']);
        $this->subscription($this->workspace(), -5, 25, ['provider' => 'razorpay']);
        $this->subscription($this->workspace(), -4, 26, ['cancel_requested' => true]);
        $report = $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('25.0%')->assertSee('Insufficient history')->viewData('retention');
        $this->assertSame(900, (int) $report['upcoming'][0]['lifetime']['USD']);
        $this->assertSame(900, $report['currencies']['USD']['floor']);
        $this->assertSame(8100, $report['currencies']['USD']['scheduled']);
        $this->assertSame(6300, $report['currencies']['USD']['forecast']);
        $this->assertNull($report['currencies']['INR']['forecast']);
    }

    public function test_sales_scores_learn_only_from_confirmed_payments_and_closed_leads(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $workspace = $this->workspace();
            DB::table('sales_leads')->insert(['user_id' => DB::table('workspaces')->where('id', $workspace)->value('owner_id'), 'plan' => 'starter', 'timeline' => $i < 10 ? 'now' : 'later', 'stage' => $i < 10 ? 'new' : 'lost', 'created_at' => now()->subDays(7), 'updated_at' => now()]);
            if ($i < 10 || $i === 20) {
                $this->subscription($workspace, $i === 20 ? -10 : -2, 22);
            }
        }
        $summary = $this->actingAs($this->admin)->get('/admin/sales')->assertOk()->assertSee('50%')->viewData('summary');
        $this->assertSame(20, $summary['examples']);
        $this->assertSame(10, $summary['counts']['won']);
        $this->assertSame(92, $summary['scores']['starter.now']);
        $this->assertSame(8, $summary['scores']['starter.later']);
    }

    public function test_trial_conversion_excludes_open_trials_and_late_upgrades(): void
    {
        $this->subscription($this->workspace(-4), -9, 21);
        $this->subscription($this->workspace(-5), -2, 28);
        $this->workspace(2);
        $this->workspace(-3);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('33.3%')->assertSee('1 of 3 paid');
    }
}
