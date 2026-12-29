<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private int $workspace;

    private const Business = ['name' => 'Design Studio', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->owner = User::factory()->create();
        $this->admin = User::factory()->create();
        config(['billing.admins' => [(string) $this->admin->id]]);
        $this->actingAs($this->owner)->post('/onboarding', self::Business);
        $this->workspace = DB::table('workspaces')->value('id');
    }

    private function ticket(): string
    {
        $this->post('/support', ['workspace' => $this->workspace, 'subject' => 'Private incident', 'body' => 'A <script>example</script>', 'category' => 'billing', 'priority' => 'urgent'])->assertSessionHasNoErrors();

        return '/support/'.DB::table('support_tickets')->value('id');
    }

    public function test_owner_cannot_access_other_tickets_or_act_as_staff(): void
    {
        $url = $this->ticket();
        $this->get('/support')->assertOk()->assertSee('Private incident');
        $this->get($url)->assertOk()->assertSee('&lt;script&gt;', false);
        $this->post($url, ['action' => 'resolve', 'body' => 'No'])->assertSessionHasErrors('action');
        $this->get('/admin/support')->assertForbidden();
        $this->post('/admin'.$url, ['action' => 'resolve', 'body' => 'No'])->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->get('/support')->assertDontSee('Private incident');
        $this->post('/support', ['workspace' => $this->workspace])->assertStatus(409);
        $this->post('/support/assist', ['workspace' => $this->workspace])->assertStatus(409);
        $this->get($url)->assertNotFound();
        $this->post($url, ['action' => 'reply', 'body' => 'No'])->assertNotFound();
        $this->assertDatabaseCount('support_messages', 1);
    }

    public function test_deadlines_reopening_and_final_rating_are_enforced(): void
    {
        $url = $this->ticket();
        $this->travel(5)->hours();
        $this->actingAs($this->admin)->get('/admin/support?status=overdue')->assertOk()->assertSee('Private incident');
        $this->get('/admin'.$url)->assertOk()->assertSee('Overdue');
        $this->post('/admin'.$url, ['action' => 'reply', 'body' => 'Please check billing.'])->assertSessionHasNoErrors();
        $first = DB::table('support_tickets')->value('first_reply_at');
        $this->assertDatabaseHas('support_tickets', ['status' => 'waiting']);
        $this->actingAs($this->owner)->post($url, ['action' => 'rate', 'rating' => 5])->assertSessionHasErrors('action');
        $this->post($url, ['action' => 'reply', 'body' => 'Checked'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_tickets', ['status' => 'open']);
        $this->actingAs($this->admin)->post('/admin'.$url, ['action' => 'resolve', 'body' => 'Fixed'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get($url)->assertSee('Submit rating');
        $this->post($url, ['action' => 'reopen', 'body' => 'Still seeing this'])->assertSessionHasNoErrors();
        $this->travel(20)->hours();
        $this->actingAs($this->admin)->get('/admin/support?status=overdue')->assertSee('Private incident');
        $this->post('/admin'.$url, ['action' => 'resolve', 'body' => 'Updated'])->assertSessionHasNoErrors();
        $this->assertSame($first, DB::table('support_tickets')->value('first_reply_at'));
        $this->actingAs($this->owner)->post($url, ['action' => 'rate', 'rating' => 6])->assertSessionHasErrors('rating');
        $this->post($url, ['action' => 'rate', 'rating' => 4])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'rate', 'rating' => 5])->assertSessionHasErrors('action');
        $this->post($url, ['action' => 'reopen', 'body' => 'Again'])->assertSessionHasErrors('action');
        $this->actingAs($this->admin)->get('/admin/support')->assertOk()->assertSee('4 / 5')->assertSee('0% of 1');
    }

    public function test_search_is_local_and_private_ai_blocks_external_lookup(): void
    {
        config(['services.openai.key' => 'test']);
        DB::table('workspaces')->update(['private_ai' => true]);
        $this->get('/help?q=partial%20payment')->assertOk()->assertSee('How do I record a partial payment?')->assertDontSee('How do I join an existing team?');
        $this->get('/help?q=xyznoresult')->assertSee('No matching articles');
        $this->get('/support')->assertDontSee('Ask AI');
        $this->post('/support/assist', ['workspace' => $this->workspace, 'question' => 'Payments', 'consent' => 1])->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('workspace_ai_usage', 0);
    }

    public function test_ai_returns_only_curated_help_with_explicit_consent(): void
    {
        $this->ticket();
        config(['services.openai.key' => 'test']);
        $response = fn (string $topic): array => ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['topic' => $topic])]]]]];
        Http::fake(['api.openai.com/*' => Http::sequence()->push($response('article_0'))->push($response('unknown-instruction'))]);
        $data = ['workspace' => $this->workspace, 'question' => 'How do I set up my business?'];
        $this->post('/support/assist', $data)->assertSessionHasErrors('consent');
        $this->post('/support/assist', $data + ['consent' => 1])->assertRedirect(route('support'));
        $this->get('/support')->assertSee('How do I set up my workspace?');
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->body(), 'Private incident') && ! str_contains($request->body(), 'Design Studio'));
        $this->post('/support/assist', $data + ['consent' => 1])->assertSessionHasErrors('question');
        $this->assertDatabaseHas('workspace_ai_usage', ['outcome' => 'matched']);
        $this->assertDatabaseHas('workspace_ai_usage', ['outcome' => 'invalid']);
        $this->assertDatabaseCount('support_messages', 1);
    }
}
