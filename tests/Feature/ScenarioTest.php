<?php

namespace Tests\Feature;

use App\Jobs\DeliverPlanAlert;
use App\Mail\PlanAlert;
use App\Models\User;
use App\Services\PlanAlerts;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ScenarioTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/cash-plan/scenarios';

    private const SCENARIO = ['currency' => 'USD', 'growth' => -10, 'delay' => 1, 'category' => 'Software', 'cut' => 50, 'week' => 2, 'adjustment' => '-50.00', 'name' => 'Slow receipts'];

    private const PREFS = ['currency' => 'USD', 'action' => 'alerts', 'hour' => 12];

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 5, 12)->setTime(12, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        auth()->user()->markEmailAsVerified();
        $this->workspace = DB::table('workspaces')->value('id');
        config(['services.plan_alerts' => ['email' => false, 'whatsapp' => false, 'workspace' => $this->workspace, 'owner' => auth()->id(), 'number' => '+12025550123', 'template' => 'cash_alert'], 'services.reminders.phone_id' => '12345', 'services.reminders.token' => 'mock', 'mail.default' => 'smtp']);
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function problem(): void
    {
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '20', 'reserve' => '100'])->assertSessionHasNoErrors();
    }

    public function test_five_week_simulation_preserves_commitments_and_does_not_post_transactions(): void
    {
        $this->problem();
        for ($week = 0; $week < 8; $week++) {
            foreach (['Sales' => 10000, 'Software' => -4000] as $category => $amount) {
                DB::table('bank_entries')->insert(['workspace_id' => $this->workspace, 'posted_on' => today()->subWeeks($week)->toDateString(), 'amount' => $amount, 'currency' => 'USD', 'account' => 'Ops', 'category' => $category, 'reference' => '', 'fee' => 0, 'description' => 'Example', 'transaction_id' => fake()->uuid()]);
            }
        }
        $this->post('/cash-plan', ['action' => 'expense', 'currency' => 'USD', 'category' => 'Software', 'amount' => '30', 'due_on' => '2026-05-13', 'label' => 'Contract'])->assertSessionHasNoErrors();
        $result = $this->post(self::URL, ['action' => 'simulate'] + self::SCENARIO)->assertOk()->viewData('result');
        $this->assertSame(3500, $result['weeks'][0]['expense']);
        $this->assertSame(0, $result['weeks'][0]['income']);
        $this->assertSame(9000, $result['deferred']);
        $this->assertSame(8500, $result['savings']);
        $this->assertSame(21500, $result['closing']);
        $this->assertSame(-1500, $result['low']);
        $this->assertDatabaseCount('financial_scenarios', 0);
        $this->assertDatabaseCount('bank_entries', 16);
        $this->assertDatabaseHas('cash_expenses', ['state' => 'planned', 'amount' => 3000]);
        $this->assertDatabaseHas('cash_positions', ['balance' => 2000]);
    }

    public function test_saved_assumptions_are_recalculated_and_scoped_to_workspace_and_currency(): void
    {
        foreach ([10, 20] as $growth) {
            $this->post(self::URL, ['action' => 'save', 'growth' => $growth] + self::SCENARIO)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('financial_scenarios', 1);
        $id = DB::table('financial_scenarios')->value('id');
        $this->problem();
        $this->get(self::URL.'?scenario='.$id)->assertOk()->assertViewHas('result', fn (array $result): bool => $result['closing'] === -3000);
        $this->get(self::URL.'?currency=EUR&scenario='.$id)->assertNotFound();
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get(self::URL.'?scenario='.$id)->assertNotFound();
        $this->post(self::URL, ['action' => 'delete', 'confirm' => 1, 'currency' => 'USD', 'scenario' => $id])->assertNotFound();
        $this->assertDatabaseHas('financial_scenarios', ['growth' => 20]);
    }

    public function test_unsafe_ranges_and_non_discretionary_cuts_are_rejected(): void
    {
        $this->post(self::URL, ['action' => 'save', 'growth' => 101, 'cut' => 101, 'delay' => -1, 'category' => 'Payroll', 'week' => 6] + self::SCENARIO)->assertSessionHasErrors(['growth', 'cut', 'delay', 'category', 'week']);
        $this->post(self::URL, ['action' => 'save', 'currency' => 'JPY', 'adjustment' => '-1.25'] + self::SCENARIO)->assertSessionHasErrors('amount');
    }

    public function test_hypothetical_shortfalls_never_generate_alerts_and_preview_is_local(): void
    {
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '100', 'reserve' => '10']);
        $this->post(self::URL, ['action' => 'save', 'adjustment' => '-500'] + self::SCENARIO);
        $this->post(self::URL, self::PREFS + ['email' => 1, 'whatsapp' => 1])->assertSessionHasNoErrors();
        $this->artisan('plans:notify')->assertSuccessful();
        $this->assertDatabaseCount('plan_notifications', 0);
        $this->problem();
        $this->artisan('plans:notify')->assertSuccessful();
        $this->assertSame(2, DB::table('plan_notifications')->where('state', 'simulated')->count());
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_owner_channels_run_once_in_local_hour_with_no_raw_financial_values(): void
    {
        config(['services.plan_alerts.email' => true, 'services.plan_alerts.whatsapp' => true]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'accepted']]])]);
        DB::table('workspaces')->update(['timezone' => 'Asia/Kolkata']);
        $this->problem();
        $this->post(self::URL, ['hour' => 18, 'email' => 1, 'whatsapp' => 1] + self::PREFS)->assertSessionHasNoErrors();
        $this->artisan('plans:notify')->assertSuccessful();
        $this->assertDatabaseCount('plan_notifications', 0);
        $this->travel(30)->minutes();
        $this->artisan('plans:notify')->assertSuccessful();
        $this->artisan('plans:notify')->assertSuccessful();
        $this->assertDatabaseCount('plan_notifications', 2);
        $this->assertDatabaseHas('plan_notifications', ['channel' => 'whatsapp', 'state' => 'accepted']);
        Mail::assertSent(PlanAlert::class, fn (PlanAlert $mail): bool => $mail->hasTo(auth()->user()->email) && str_contains($mail->wording, 'USD') && ! str_contains($mail->wording, '100.00'));
        Mail::assertSentCount(1);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['to'] === '12025550123' && array_column($request['template']['components'][0]['parameters'], 'text') === ['USD', '2']);
    }

    public function test_queued_delivery_rechecks_opt_out(): void
    {
        Queue::fake();
        $this->problem();
        $this->post(self::URL, ['email' => 1] + self::PREFS);
        $this->artisan('plans:notify')->assertSuccessful();
        Queue::assertPushed(DeliverPlanAlert::class);
        $this->post(self::URL, self::PREFS);
        app(PlanAlerts::class)->deliver(DB::table('plan_notifications')->value('id'));
        $this->assertDatabaseHas('plan_notifications', ['state' => 'cancelled']);
        Mail::assertNothingSent();
    }

    public function test_reconfigured_destination_requires_new_opt_in(): void
    {
        config(['services.plan_alerts.whatsapp' => true]);
        $this->problem();
        $this->post(self::URL, ['whatsapp' => 1] + self::PREFS);
        config(['services.plan_alerts.number' => '+12025550199']);
        $this->artisan('plans:notify')->assertSuccessful();
        $this->assertDatabaseHas('plan_notifications', ['state' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_uncertain_provider_result_is_never_replayed(): void
    {
        config(['services.plan_alerts.whatsapp' => true]);
        Http::fake(['graph.facebook.com/*' => Http::response([], 503)]);
        $this->problem();
        $this->post(self::URL, ['whatsapp' => 1] + self::PREFS);
        $this->artisan('plans:notify')->assertSuccessful();
        app(PlanAlerts::class)->deliver(DB::table('plan_notifications')->value('id'));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('plan_notifications', ['state' => 'unknown']);
    }

    public function test_optimization_respects_timing_and_reports_infeasible_shortfalls(): void
    {
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '150', 'reserve' => '100']);
        foreach (range(0, 3) as $week) {
            DB::table('bank_entries')->insert(['workspace_id' => $this->workspace, 'posted_on' => today()->subWeeks($week)->toDateString(), 'amount' => -2000, 'currency' => 'USD', 'account' => 'Ops', 'category' => 'Software', 'reference' => '', 'fee' => 0, 'description' => 'Software', 'transaction_id' => fake()->uuid()]);
        }
        $input = ['action' => 'simulate', 'adjustment' => '0', 'cut' => 0, 'week' => 1] + self::SCENARIO;
        $this->post(self::URL, $input)->assertOk()->assertSee('A further 50% cut');
        $this->post(self::URL, ['adjustment' => '-100'] + $input)->assertOk()->assertSee('peak shortfall of USD 50.00');
    }

    public function test_resolved_base_alert_is_cancelled_before_delivery(): void
    {
        Queue::fake();
        $this->problem();
        $this->post(self::URL, ['email' => 1] + self::PREFS);
        $this->artisan('plans:notify')->assertSuccessful();
        $this->post('/cash-plan', ['action' => 'position', 'currency' => 'USD', 'balance' => '200', 'reserve' => '100']);
        app(PlanAlerts::class)->deliver(DB::table('plan_notifications')->value('id'));
        $this->assertDatabaseHas('plan_notifications', ['state' => 'cancelled']);
        Mail::assertNothingSent();
    }
}
