<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkspaceGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WorkspaceGuideTest extends TestCase
{
    use RefreshDatabase;

    private const Business = ['name' => 'Willow', 'industry' => 'agency', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'Asia/Kolkata'];

    private User $owner;

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 4, 1)->setTime(22, 0));
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->post('/onboarding', self::Business)->assertSessionHasNoErrors();
        $this->workspace = DB::table('workspaces')->value('id');
    }

    private function invoice(): void
    {
        $this->post('/invoices', ['number' => 'INV-01', 'description' => 'Original', 'new_name' => 'Studio', 'new_email' => 'studio@example.test', 'issued_on' => '2026-03-01', 'due_on' => '2026-03-15', 'amount' => '125.50'])->assertSessionHasNoErrors();
    }

    public function test_practice_tour_is_repeat_safe_and_never_touches_the_ledger(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $this->get('/getting-started')->assertOk()->assertSee('2 of 5 complete');
        foreach ([1, 2, 3] as $step) {
            $this->get('/getting-started?step='.$step)->assertOk()->assertSee("Step $step of 4");
        }
        $this->get('/getting-started?step=3&answer=receipt')->assertSee('try again');
        $this->get('/getting-started?step=4')->assertRedirect(route('guide', ['step' => 3]));
        $this->get('/getting-started?step=4&answer=promise')->assertOk()->assertSee('balance to 600');
        $payload = ['action' => 'complete', 'workspace' => $this->workspace];
        $this->post('/getting-started', $payload)->assertSessionHasErrors('answer');
        $this->post('/getting-started', $payload + ['answer' => 'promise'])->assertRedirect(route('guide'));
        $stamp = DB::table('workspaces')->value('tour_completed_at');
        $this->assertNotNull($stamp);
        $this->travel(1)->hour();
        $this->post('/getting-started', $payload + ['answer' => 'promise']);
        $this->assertSame($stamp, DB::table('workspaces')->value('tour_completed_at'));
        $this->get('/getting-started')->assertSee('3 of 5 complete')->assertSee('Replay tour');
        foreach (['workspace_customers', 'workspace_invoices', 'workspace_payments', 'workspace_recovery', 'workspace_communications'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_template_is_optional_local_and_excluded_from_edits(): void
    {
        $this->get('/invoices/create')->assertOk()->assertViewHas('suggestedDue', null)->assertDontSee('value="Monthly service retainer"', false);
        $this->get('/invoices/create?template=1')->assertOk()->assertSee('value="Monthly service retainer"', false)->assertSee('2026-05-02');
        $this->put('/workspaces/'.$this->workspace, ['industry' => 'invalid'] + self::Business)->assertSessionHasErrors('industry');
        $this->invoice();
        $id = DB::table('workspace_invoices')->value('id');
        $this->get("/invoices/$id/edit?template=1")->assertOk()->assertSee('Original')->assertDontSee('Monthly service retainer');
        $this->get('/getting-started')->assertOk()->assertSee('4 of 5 complete')->assertSee('Review overdue balances');
    }

    public function test_hidden_state_is_workspace_scoped_and_sample_dashboard_skips_checklist(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee('Setup checklist');
        $this->get('/dashboard?sample=1')->assertDontSee('Setup checklist');
        $this->post('/getting-started', ['workspace' => $this->workspace, 'action' => 'hide'])->assertRedirect();
        $this->get('/dashboard')->assertDontSee('Setup checklist');
        $this->post('/getting-started', ['workspace' => $this->workspace, 'action' => 'show'])->assertRedirect();
        $this->get('/dashboard')->assertSee('Setup checklist');
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->post('/getting-started', ['workspace' => $this->workspace, 'action' => 'hide'])->assertStatus(409);
        $this->assertDatabaseHas('workspaces', ['id' => $this->workspace, 'guide_hidden' => false]);
    }

    public function test_activation_rate_counts_only_mature_workspaces_and_timely_invoices(): void
    {
        $this->invoice();
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->travel(8)->days();
        $this->invoice();
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->assertSame(['total' => 3, 'tour' => 0, 'invoice' => 2, 'eligible' => 2, 'activated' => 1], app(WorkspaceGuide::class)->analytics()['Creative agency']);
        config(['billing.admins' => [(string) $this->owner->id]]);
        $this->get('/admin')->assertForbidden();
        $this->actingAs($this->owner)->get('/admin')->assertOk()->assertSee('50% (1 of 2)');
    }
}
