<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $agent;

    private int $workspace;

    private int $invoice;

    private string $board;

    private string $url;

    private function prepareTeam(): void
    {
        $this->freezeTime();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->owner = User::firstOrFail();
        $this->agent = User::factory()->create();
        $this->workspace = DB::table('workspaces')->value('id');
        $this->invoice = DB::table('workspace_invoices')->where('number', 'DR-105')->value('id');
        $this->board = "/team/$this->workspace";
        $this->url = "$this->board/cases/$this->invoice";
    }

    private function asUser(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user);
    }

    private function invite(): string
    {
        $this->asUser($this->owner);
        $this->post("$this->board/members", ['action' => 'invite', 'email' => $this->agent->email, 'role' => 'agent'])->assertRedirect($this->board)->assertSessionHas('team_code');

        return session('team_code');
    }

    private function assignAgent(): void
    {
        $code = $this->invite();
        $this->asUser($this->agent);
        $this->post('/team/join', ['invite' => $code])->assertRedirect($this->board);
        $this->post('/team/join', ['invite' => $code])->assertSessionHasErrors('invite');
        $this->asUser($this->owner);
        $this->post($this->url, ['action' => 'assign', 'agent' => $this->agent->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'agent_id' => $this->agent->id]);
        $this->asUser($this->agent);
    }

    public function test_private_invitation_requires_matching_account_and_expires(): void
    {
        $this->prepareTeam();
        $this->get('/team')->assertRedirect('/login');
        $code = $this->invite();
        $this->get($this->board)->assertSee($code);
        $this->get($this->board)->assertDontSee($code);
        $this->post('/team/join', ['invite' => $code])->assertSessionHasErrors('invite');
        $this->asUser($this->agent);
        $this->get($this->board)->assertNotFound();
        $this->travel(49)->hours();
        $this->post('/team/join', ['invite' => $code])->assertSessionHasErrors('invite');
        $this->assertDatabaseHas('team_members', ['email' => $this->agent->email, 'user_id' => null]);
    }

    public function test_agents_only_see_assigned_cases_and_lose_access_after_removal(): void
    {
        $this->prepareTeam();
        $this->assignAgent();
        $this->get('/team')->assertOk()->assertSee('Harbor Design Studio');
        $this->get($this->board)->assertOk()->assertSee('DR-105')->assertDontSee('DR-109')->assertDontSee('Team audit log');
        $this->get("$this->board?invoice=".($this->invoice + 1))->assertNotFound();
        $this->post("$this->board/cases/".($this->invoice + 1), ['action' => 'note', 'note' => 'Invisible'])->assertNotFound();
        $this->post($this->url, ['action' => 'assign'])->assertForbidden();
        $this->post("$this->board/members", ['action' => 'invite'])->assertForbidden();
        $this->post($this->url, ['action' => 'note', 'note' => '<b>Internal</b>'])->assertRedirect();
        $this->get("$this->board?invoice=$this->invoice")->assertOk()->assertSee('<b>Internal</b>')->assertDontSee('<b>Internal</b>', false);
        $this->asUser($this->owner);
        $this->get("/invoices/$this->invoice")->assertOk()->assertDontSee('Internal</b>');
        $this->post("$this->board/members", ['action' => 'remove', 'member' => DB::table('team_members')->value('id')])->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'agent_id' => null]);
        $this->assertDatabaseHas('team_events', ['note' => '<b>Internal</b>', 'actor_id' => $this->agent->id]);
        $this->asUser($this->agent);
        $this->get($this->board)->assertNotFound();
        $this->post($this->url, ['action' => 'note', 'note' => 'Late'])->assertNotFound();
    }

    public function test_escalations_require_reasons_and_manager_review_and_preserve_payments(): void
    {
        $this->prepareTeam();
        $this->assignAgent();
        $this->post($this->url, ['action' => 'escalate'])->assertSessionHasErrors('note');
        $this->post($this->url, ['action' => 'escalate', 'note' => 'Check contract'])->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['invoice_id' => $this->invoice, 'stage' => 'escalated', 'review_by' => now()->addDay()]);
        $this->post($this->url, ['action' => 'acknowledge'])->assertForbidden();
        $this->travel(25)->hours();
        $this->asUser($this->owner);
        $this->get("$this->board?filter=escalated")->assertSee('Overdue')->assertSee('DR-105')->assertDontSee('DR-109');
        $this->post($this->url, ['action' => 'resolve', 'note' => 'Done'])->assertSessionHasErrors('action');
        $this->post("$this->board/members", ['action' => 'role', 'role' => 'manager', 'member' => DB::table('team_members')->value('id')])->assertRedirect();
        $this->asUser($this->agent);
        $this->get($this->board)->assertSee('Team audit log')->assertSee('DR-109');
        $this->post("$this->board/members", ['action' => 'remove'])->assertForbidden();
        $this->post($this->url, ['action' => 'acknowledge'])->assertRedirect();
        $this->post($this->url, ['action' => 'resolve', 'note' => 'Reviewed contract'])->assertRedirect();
        $this->assertDatabaseHas('team_cases', ['stage' => 'resolved', 'review_by' => null]);
        $this->assertDatabaseHas('team_events', ['action' => 'Resolved', 'note' => 'Reviewed contract']);
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_team_history_cannot_be_transferred_to_another_customer(): void
    {
        $this->prepareTeam();
        $this->asUser($this->owner);
        $bill = DB::table('workspace_invoices')->where('number', 'DR-109')->first();
        $this->post("$this->board/cases/$bill->id", ['action' => 'note', 'note' => 'Private history'])->assertRedirect();
        $other = DB::table('workspace_customers')->where('id', '!=', $bill->customer_id)->value('id');
        $this->put("/invoices/$bill->id", ['customer_id' => $other, 'number' => 'DR-109', 'issued_on' => $bill->issued_on, 'due_on' => $bill->due_on, 'description' => 'Design', 'amount' => '123'])->assertSessionHasErrors('customer_id');
        $this->assertDatabaseHas('workspace_invoices', ['id' => $bill->id, 'customer_id' => $bill->customer_id]);
    }

    public function test_foreign_invoices_and_non_members_cannot_be_assigned(): void
    {
        $this->prepareTeam();
        $this->asUser($this->agent);
        $this->post('/onboarding', ['name' => 'Second', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $other = DB::table('workspaces')->where('owner_id', $this->agent->id)->value('id');
        $this->post("/team/$other/cases/$this->invoice", ['action' => 'assign'])->assertNotFound();
        $this->asUser($this->owner);
        $this->post($this->url, ['action' => 'assign', 'agent' => $this->agent->id])->assertUnprocessable();
        $this->assertDatabaseCount('team_events', 0);
    }
}
