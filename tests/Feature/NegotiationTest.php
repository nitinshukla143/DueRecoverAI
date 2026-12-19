<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NegotiationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $invoice;

    private string $url;

    private string $portal;

    private function setupPlan(string $number = 'DR-105'): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->startOfDay());
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        config(['services.openai.key' => null]);
        $this->owner = User::firstOrFail();
        $this->invoice = DB::table('workspace_invoices')->where('number', $number)->value('id');
        $this->url = "/negotiations/$this->invoice";
        $this->actingAs($this->owner)->post("/invoices/$this->invoice/portal")->assertRedirect();
        $this->portal = session('portal_link_'.$this->invoice);
    }

    private function terms(): array
    {
        return ['previous' => 0, 'parts' => 3, 'first_due' => '2027-01-31', 'cadence' => 'monthly', 'discount' => 0];
    }

    private function offer(int $discount = 0): int
    {
        $this->post($this->url, ['action' => 'propose', 'discount' => $discount] + $this->terms())->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::table('payment_plans')->latest('id')->value('id');
        $this->post($this->url, ['action' => 'approve', 'previous' => $id])->assertSessionHasNoErrors()->assertRedirect();

        return $id;
    }

    private function guest(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    private function pay(string $amount, string $reference): void
    {
        $this->actingAs($this->owner)->post("/invoices/$this->invoice/payments", ['amount' => $amount, 'reference' => $reference, 'paid_on' => today()->toDateString()])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_accepted_credit_is_not_cash_and_late_installments_clear_with_receipts(): void
    {
        $this->setupPlan();
        $this->post('/negotiations/rules', ['plan_limit' => 4, 'term_limit' => 120, 'discount_limit' => 10])->assertSessionHasNoErrors();
        $id = $this->offer(10);
        $this->assertDatabaseHas('workspace_invoices', ['id' => $this->invoice, 'settlement_credit' => 0]);
        $this->guest();
        $this->get($this->portal)->assertOk()->assertSee('2027-02-28')->assertSee('2027-03-31')->assertSee('USD 225.00');
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id, 'discount' => 50])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('workspace_invoices', ['id' => $this->invoice, 'settlement_credit' => 7500, 'active_plan_id' => $id]);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->get($this->portal)->assertSee('USD 675.00')->assertSee('USD 400.00')->assertSee('Due today');
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->pay('100', 'First');
        $this->get('/negotiations?filter=missed')->assertOk()->assertDontSee('DR-105');
        $this->travel(1)->day();
        $this->get('/dashboard')->assertOk()->assertSee('1 plan with missed installments');
        $this->get('/analytics')->assertOk();
        $this->get('/negotiations?filter=missed')->assertOk()->assertSee('DR-105')->assertSee('USD 125.00 past due');
        $this->get("/negotiations?invoice=$this->invoice")->assertOk()->assertSee('Missed')->assertSee('USD 125.00 left');
        $this->post("/invoices/$this->invoice/payments", ['amount' => '576', 'reference' => 'Too much', 'paid_on' => today()->toDateString()])->assertSessionHasErrors('amount');
        $this->pay('575', 'Final');
        $this->assertDatabaseHas('payment_plans', ['id' => $id, 'state' => 'completed']);
        $this->assertEquals(107500, DB::table('workspace_payments')->where('invoice_id', $this->invoice)->sum('amount'));
        $this->get('/negotiations?filter=missed')->assertDontSee('DR-105');
        $this->get("/invoices/$this->invoice")->assertSee('USD 0.00')->assertSee('Settlement credit');
    }

    public function test_requests_and_counters_require_fresh_owner_approval(): void
    {
        $this->setupPlan();
        $this->guest();
        $this->post("$this->portal/plan", ['action' => 'request', 'discount' => 30] + $this->terms())->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::table('payment_plans')->value('id');
        $this->assertDatabaseHas('payment_plans', ['id' => $id, 'state' => 'requested', 'credit' => 0]);
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->actingAs($this->owner)->post($this->url, ['action' => 'approve', 'previous' => $id])->assertSessionHasNoErrors();
        $this->guest();
        $this->post("$this->portal/plan", ['action' => 'request', 'parts' => 4, 'previous' => $id] + $this->terms())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payment_plans', ['id' => $id, 'state' => 'replaced']);
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->assertDatabaseHas('payment_plans', ['parts' => 4, 'state' => 'requested', 'approved_by' => null]);
    }

    public function test_acceptance_cancels_scheduled_reminders_and_forecasts_installments(): void
    {
        $this->setupPlan();
        $entry = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $this->invoice, 'kind' => 'reminder', 'body' => 'Please pay', 'state' => 'approved', 'balance' => 75000, 'source' => 'Fixture']);
        DB::table('workspace_communications')->insert(['recovery_id' => $entry, 'authorized_by' => $this->owner->id, 'channel' => 'email', 'live' => false, 'recipient' => 'accounts0@example.test', 'body' => 'Please pay', 'timezone' => 'UTC', 'scheduled_at' => now()->addDay(), 'step' => 1]);
        $id = $this->offer();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'scheduled']);
        $this->guest();
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_communications', ['status' => 'cancelled', 'reason' => 'Payment plan accepted']);
        $this->actingAs($this->owner);
        $report = $this->get('/analytics?days=90')->assertOk();
        $this->assertSame(25000, $report->viewData('weeks')['2027-02-28']['promise']);
        $this->get('/invoices/'.$this->invoice.'/pdf')->assertOk();
        $this->post('/workflows', ['name' => 'Past due', 'signal' => 'overdue', 'effect' => 'both', 'days' => 7, 'currency' => 'USD', 'mode' => 'simulate'])->assertSee('Active installment plan');
    }

    public function test_private_draft_and_stale_offers_cannot_change_money(): void
    {
        $this->setupPlan();
        $this->post($this->url, ['action' => 'suggest', 'previous' => 0])->assertSessionHasNoErrors();
        $id = DB::table('payment_plans')->value('id');
        $this->get($this->portal)->assertDontSee('Local suggestion')->assertDontSee('Accept plan');
        $this->get("/negotiations?invoice=$this->invoice")->assertSee('Local suggestion');
        $this->post($this->url, ['action' => 'approve', 'previous' => $id])->assertSessionHasNoErrors();
        $this->pay('25', 'Changed');
        $this->assertDatabaseHas('payment_plans', ['id' => $id, 'state' => 'stale']);
        $this->guest();
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        Http::assertNothingSent();
    }

    public function test_discounts_duration_and_expired_offers_are_rechecked(): void
    {
        $this->setupPlan();
        $this->post($this->url, ['action' => 'propose', 'discount' => 5] + $this->terms())->assertSessionHasErrors('plan');
        $this->post($this->url, ['action' => 'propose', 'first_due' => '2027-07-30'] + $this->terms())->assertSessionHasErrors('plan');
        $this->assertDatabaseCount('payment_plans', 0);
        $id = $this->offer();
        $this->guest();
        $this->travel(1)->day();
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->post("$this->portal/plan", ['action' => 'decline', 'previous' => $id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payment_plans', ['state' => 'declined']);
    }

    public function test_dispute_and_other_business_block_approval(): void
    {
        $this->setupPlan('DR-107');
        $this->post($this->url, ['action' => 'propose'] + $this->terms())->assertSessionHasNoErrors();
        $id = DB::table('payment_plans')->value('id');
        $this->post($this->url, ['action' => 'approve', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->guest();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get("/negotiations?invoice=$this->invoice")->assertNotFound();
        $this->post($this->url, ['action' => 'withdraw', 'previous' => $id])->assertNotFound();
        $this->assertDatabaseHas('payment_plans', ['state' => 'draft']);
    }

    public function test_remainder_is_exact_and_owner_cannot_accept_through_preview(): void
    {
        $this->setupPlan();
        $this->post($this->url, ['action' => 'propose', 'parts' => 6] + $this->terms())->assertSessionHasNoErrors();
        $draft = DB::table('payment_plans')->value('id');
        $this->post($this->url, ['action' => 'withdraw', 'previous' => $draft])->assertSessionHasNoErrors();
        $this->pay('0.01', 'Odd');
        $id = $this->offer();
        $this->get($this->portal)->assertOk()->assertSee('USD 250.00')->assertSee('USD 249.99');
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertForbidden();
        $this->assertDatabaseHas('payment_plans', ['id' => $id, 'state' => 'offered']);
        $this->post('/negotiations/rules', ['plan_limit' => 2, 'discount_limit' => 0, 'term_limit' => 30])->assertSessionHasNoErrors();
        $this->guest();
        $this->post("$this->portal/plan", ['action' => 'accept', 'previous' => $id])->assertSessionHasErrors('plan');
        $this->assertDatabaseHas('workspace_invoices', ['id' => $this->invoice, 'active_plan_id' => null]);
    }

    public function test_ai_is_constrained_to_allowed_schedules_and_never_publishes(): void
    {
        $this->setupPlan();
        config(['services.openai.key' => 'fixture']);
        $response = fn (string $choice): array => ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['schedule' => $choice])]]]]];
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()->push($response('monthly_99'))->push($response('weekly_4'))]);
        $this->post($this->url, ['action' => 'suggest', 'previous' => 0])->assertSessionHasErrors('assistant');
        $this->assertDatabaseCount('payment_plans', 0);
        $this->post($this->url, ['action' => 'suggest', 'previous' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payment_plans', ['state' => 'draft', 'source' => 'OpenAI', 'parts' => 4, 'credit' => 0, 'approved_by' => null]);
        Http::assertSent(fn (Request $request): bool => ! str_contains($request['input'], 'DR-105') && ! str_contains($request['input'], 'Juniper'));
    }
}
