<?php

namespace Tests\Feature;

use App\Jobs\DeliverFinanceSummary;
use App\Mail\PlanAlert;
use App\Models\User;
use App\Services\FinanceMonitor;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FinanceMonitorTest extends TestCase
{
    use RefreshDatabase;

    private const PREFS = ['currency' => 'USD', 'action' => 'monitor', 'enabled' => 1, 'hour' => 12, 'email' => 1, 'whatsapp' => 1];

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

    private function review(): int
    {
        $this->post('/command-center', self::PREFS)->assertSessionHasNoErrors();
        $this->artisan('finance:monitor')->assertSuccessful();

        return DB::table('finance_reviews')->value('id');
    }

    public function test_weekly_medians_and_daily_snapshot_require_owner_approval(): void
    {
        foreach ([1, 8, 15, 22, 35] as $day) {
            foreach (['Sales' => ($day === 1 ? 7000 : 10000), 'Payroll' => ($day === 1 ? -1300 : -1000), 'Transfer' => -9000] as $category => $amount) {
                DB::table('bank_entries')->insert(['workspace_id' => $this->workspace, 'transaction_id' => fake()->uuid(), 'account' => 'Operating', 'posted_on' => today()->subDays($day)->toDateString(), 'currency' => 'USD', 'amount' => $amount, 'fee' => 0, 'description' => 'Private vendor', 'category' => $category, 'reference' => '']);
            }
        }
        $id = $this->review();
        $this->artisan('finance:monitor')->assertSuccessful();
        $this->assertDatabaseCount('finance_reviews', 1);
        $this->assertDatabaseHas('finance_reviews', ['email' => 'simulated', 'whatsapp' => 'simulated']);
        $this->assertStringNotContainsString('Reconcile', DB::table('finance_reviews')->value('snapshot'));
        $this->get('/command-center')->assertSee('Sales down 30%')->assertSee('Spending up 30%');
        $this->assertDatabaseCount('executive_actions', 0);
        $approval = ['action' => 'approve', 'currency' => 'USD', 'review' => $id, 'title' => 'Injected'];
        $this->post('/command-center', ['currency' => 'GBP'] + $approval)->assertNotFound();
        $this->post('/command-center', $approval)->assertRedirect();
        $this->post('/command-center', $approval)->assertNotFound();
        $this->assertDatabaseCount('executive_actions', 1);
        $this->assertDatabaseHas('executive_actions', ['title' => 'Reconcile the flagged week against bank statements and check for missing entries.', 'due_on' => '2026-05-12']);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_dismissal_and_expiry_prevent_execution(): void
    {
        $id = $this->review();
        $this->get('/command-center')->assertSee('Comparable metrics · 0 of 2');
        $this->post('/command-center', ['action' => 'dismiss', 'review' => $id, 'currency' => 'USD'])->assertRedirect();
        $this->assertDatabaseHas('finance_reviews', ['decision' => 'dismissed']);
        $this->travel(1)->days();
        $this->artisan('finance:monitor')->assertSuccessful();
        $this->assertDatabaseCount('finance_reviews', 2);
        $this->travel(1)->days();
        $this->post('/command-center', ['action' => 'approve', 'review' => DB::table('finance_reviews')->max('id'), 'currency' => 'USD'])->assertNotFound();
        $this->assertDatabaseCount('executive_actions', 0);
    }

    public function test_summaries_use_local_hour_and_counts_only_once(): void
    {
        config(['services.plan_alerts.email' => true, 'services.plan_alerts.whatsapp' => true, 'services.plan_alerts.summary_template' => 'daily_review']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'accepted']]])]);
        DB::table('workspaces')->update(['timezone' => 'Asia/Kolkata']);
        $this->post('/command-center', ['hour' => 18] + self::PREFS);
        $this->artisan('finance:monitor')->assertSuccessful();
        $this->assertDatabaseCount('finance_reviews', 0);
        $this->travel(30)->minutes();
        $this->artisan('finance:monitor')->assertSuccessful();
        $this->assertDatabaseHas('finance_reviews', ['whatsapp' => 'accepted']);
        app(FinanceMonitor::class)->deliver(DB::table('finance_reviews')->value('id'), 'whatsapp');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r['to'] === '12025550123' && $r['template']['name'] === 'daily_review' && array_column($r['template']['components'][0]['parameters'], 'text') === ['USD', '0', '0']);
        Mail::assertSent(PlanAlert::class, fn (PlanAlert $mail): bool => $mail->summary && $mail->hasTo(auth()->user()->email) && str_contains($mail->wording, '0 anomaly flags'));
    }

    public function test_destination_changes_and_revocation_cancel_pending_summaries(): void
    {
        Queue::fake();
        config(['services.plan_alerts.email' => true, 'services.plan_alerts.whatsapp' => true]);
        $id = $this->review();
        Queue::assertPushed(DeliverFinanceSummary::class, 2);
        config(['services.plan_alerts.number' => '+12025550199']);
        app(FinanceMonitor::class)->deliver($id, 'whatsapp');
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'monitor', 'hour' => 12]);
        app(FinanceMonitor::class)->deliver($id, 'email');
        $this->assertDatabaseHas('finance_reviews', ['whatsapp' => 'cancelled', 'email' => 'cancelled']);
        $this->travel(1)->days();
        $this->artisan('finance:monitor')->assertSuccessful();
        $this->assertDatabaseCount('finance_reviews', 1);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_follow_ups_use_topic_until_clear_without_external_calls(): void
    {
        foreach (['How profitable are we?', 'Why?', 'What next?'] as $question) {
            $this->post('/command-center', ['currency' => 'USD', 'action' => 'ask', 'question' => $question])->assertRedirect();
        }
        $this->get('/command-center')->assertSee('in Sales credits less')->assertSee('Verify Sales credits');
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'clear']);
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'ask', 'question' => 'Why?']);
        $this->get('/command-center')->assertDontSee('in Sales credits less');
        Http::assertNothingSent();
    }

    public function test_optional_ai_follow_up_sends_topic_without_prior_question(): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"intent":"explain"}']]]]])]);
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'ask', 'question' => 'private overdue details']);
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'interpret', 'question' => 'Can you unpack this?', 'consent' => 1])->assertRedirect();
        Http::assertSent(fn (Request $r): bool => ! str_contains($r['input'], 'private overdue details') && str_contains($r['input'], 'How much is overdue?'));
        $this->get('/command-center')->assertSee('Balances deduct receipts');
    }
}
