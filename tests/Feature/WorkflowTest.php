<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private int $workspace;

    private int $invoice;

    private const RULE = ['name' => 'Late balances', 'days' => 7, 'currency' => 'USD', 'signal' => 'overdue', 'effect' => 'both'];

    private function prepareWorkspace(): void
    {
        $this->freezeTime();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->workspace = DB::table('workspaces')->value('id');
        $this->invoice = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
    }

    private function agent(): User
    {
        $user = User::factory()->create();
        DB::table('team_members')->insert(['workspace_id' => $this->workspace, 'user_id' => $user->id, 'role' => 'agent', 'email' => $user->email]);

        return $user;
    }

    private function save(array $options = []): int
    {
        $this->post('/workflows', $options + ['mode' => 'save'] + self::RULE)->assertSessionHasNoErrors()->assertRedirect();

        return DB::table('collection_workflows')->max('id');
    }

    public function test_simulation_explains_holds_and_does_not_write(): void
    {
        $this->prepareWorkspace();
        $agent = $this->agent();
        $this->post('/workflows', ['mode' => 'simulate'] + self::RULE)->assertOk()->assertSee('1 case would change')->assertSee('Assign to '.$agent->email)->assertSee('Active promise')->assertSee('Use a dispute rule')->assertDontSee('DR-104')->assertDontSee('DR-109');
        $this->assertDatabaseCount('collection_workflows', 0);
        $this->assertDatabaseCount('team_events', 0);
        $this->assertDatabaseCount('team_cases', 0);
        Http::assertNothingSent();
    }

    public function test_scheduler_preserves_pauses_and_existing_actions_and_raises_alerts_once(): void
    {
        $this->prepareWorkspace();
        $agent = $this->agent();
        $id = $this->save(['signal' => 'partial', 'minimum' => '750.00']);
        $this->get("/workflows?preview=$id")->assertOk()->assertSee('DR-105');
        $this->post("/workflows/$id", ['action' => 'run'])->assertStatus(409);
        $this->artisan('workflows:run')->assertSuccessful();
        $this->assertDatabaseCount('team_cases', 0);
        $this->post("/workflows/$id", ['action' => 'activate'])->assertRedirect();
        $this->artisan('workflows:run')->assertSuccessful();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'agent_id' => $agent->id, 'stage' => 'escalated', 'review_by' => now()->addDay()]);
        $this->get('/dashboard')->assertOk()->assertSee('1 awaiting escalation review');
        $this->travel(25)->hours();
        $this->artisan('workflows:run')->assertSuccessful();
        $this->get("/team/$this->workspace")->assertOk()->assertSee('1 past deadline');
        $this->assertSame(2, DB::table('team_events')->where('workflow_id', $id)->count());
        $this->post("/team/$this->workspace/cases/$this->invoice", ['action' => 'assign'])->assertRedirect();
        $this->post("/workflows/$id", ['action' => 'run'])->assertSessionHas('status', '0 cases updated.');
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'agent_id' => null]);
        $this->post("/workflows/$id", ['action' => 'pause'])->assertRedirect();
        $this->assertDatabaseHas('collection_workflows', ['id' => $id, 'active' => false]);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->assertDatabaseCount('workspace_communications', 0);
    }

    public function test_assignments_balance_work_across_agents_without_replacing_people(): void
    {
        $this->prepareWorkspace();
        $first = $this->agent();
        $second = $this->agent();
        $future = DB::table('workspace_invoices')->where('number', 'DR-109')->value('id');
        DB::table('team_cases')->insert(['invoice_id' => $future, 'agent_id' => $first->id]);
        $id = $this->save(['effect' => 'assign']);
        $this->post("/workflows/$id", ['action' => 'activate'])->assertRedirect();
        $this->post("/workflows/$id", ['action' => 'run'])->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'agent_id' => $second->id]);
        $this->travel(30)->days();
        $this->artisan('workflows:run')->assertSuccessful();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $future, 'agent_id' => $first->id]);
        $this->assertDatabaseHas('team_cases', ['invoice_id' => DB::table('workspace_invoices')->where('number', 'DR-106')->value('id'), 'agent_id' => $first->id]);
    }

    public function test_dispute_escalation_without_agents_and_missed_promise_after_receipt(): void
    {
        $this->prepareWorkspace();
        $id = $this->save(['signal' => 'dispute']);
        $this->get("/workflows?preview=$id")->assertSee('No joined agents')->assertSee('DR-107');
        $this->post("/workflows/$id", ['action' => 'activate'])->assertRedirect();
        $this->post("/workflows/$id", ['action' => 'run'])->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['stage' => 'escalated', 'agent_id' => null]);
        $this->travel(10)->days();
        $this->post('/workflows', ['mode' => 'simulate', 'signal' => 'missed'] + self::RULE)->assertSee('DR-106');
        $invoice = DB::table('workspace_invoices')->where('number', 'DR-106')->first();
        $this->post("/invoices/$invoice->id/payments", ['amount' => '1275', 'reference' => 'Actual receipt', 'paid_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/workflows', ['mode' => 'simulate', 'signal' => 'missed'] + self::RULE)->assertDontSee('DR-106');
    }

    public function test_large_runs_continue_after_the_limit_and_respect_resolved_cases(): void
    {
        $this->prepareWorkspace();
        DB::table('team_cases')->insert(['invoice_id' => $this->invoice, 'stage' => 'resolved']);
        $template = (array) DB::table('workspace_invoices')->find($this->invoice);
        unset($template['id']);
        $rows = [];
        foreach (range(1, 101) as $number) {
            $rows[] = ['number' => "BATCH-$number"] + $template;
        }
        DB::table('workspace_invoices')->insert($rows);
        $id = $this->save(['effect' => 'escalate']);
        $this->post("/workflows/$id", ['action' => 'activate'])->assertRedirect();
        $this->artisan('workflows:run')->assertSuccessful();
        $this->assertSame(100, DB::table('team_events')->where('workflow_id', $id)->count());
        $this->get("/workflows?preview=$id")->assertSee('BATCH-101')->assertSee('1 case would change');
        $this->artisan('workflows:run')->assertSuccessful();
        $this->assertSame(101, DB::table('team_events')->where('workflow_id', $id)->count());
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'stage' => 'resolved']);
    }

    public function test_owners_cannot_view_or_control_foreign_rules(): void
    {
        $this->get('/workflows')->assertRedirect('/login');
        $this->prepareWorkspace();
        $id = $this->save();
        $agent = $this->agent();
        auth()->logout();
        $this->flushSession();
        $this->actingAs($agent)->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->get('/workflows')->assertOk()->assertDontSee('Late balances');
        $this->get("/workflows?preview=$id")->assertNotFound();
        $this->post("/workflows/$id", ['action' => 'activate'])->assertNotFound();
        $this->assertDatabaseHas('collection_workflows', ['id' => $id, 'active' => false]);
    }

    public function test_only_supported_conditions_and_currency_amounts_are_accepted(): void
    {
        $this->prepareWorkspace();
        $this->post('/workflows', ['mode' => 'save', 'signal' => 'unknown', 'days' => 0, 'currency' => 'XYZ', 'effect' => 'send'] + self::RULE)->assertSessionHasErrors(['signal', 'days', 'currency', 'effect']);
        $this->post('/workflows', ['mode' => 'save', 'minimum' => '10.325'] + self::RULE)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('collection_workflows', 0);
    }
}
