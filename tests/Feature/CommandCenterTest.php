<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CommandCenter;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommandCenterTest extends TestCase
{
    use RefreshDatabase;

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 6, 1)->setTime(10, 0));
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $this->workspace = DB::table('workspaces')->value('id');
        Http::preventStrayRequests();
        config(['services.openai.key' => null]);
    }

    private function row(int $amount, string $category, int $days = 0, string $currency = 'USD'): void
    {
        DB::table('bank_entries')->insert(['workspace_id' => $this->workspace, 'transaction_id' => fake()->uuid(), 'account' => 'Operating', 'posted_on' => today()->subDays($days)->toDateString(), 'currency' => $currency, 'amount' => $amount, 'fee' => 0, 'description' => 'Private vendor', 'category' => $category, 'reference' => '']);
    }

    public function test_thresholds_use_adjacent_windows_and_only_operating_entries(): void
    {
        $this->row(10000, 'Sales', 59);
        $this->row(-4000, 'Payroll', 30);
        $this->row(7500, 'Sales', 29);
        $this->row(-5000, 'Payroll');
        $this->row(-9000, 'Transfer');
        $this->row(99999, 'Sales', 60);
        $this->row(99999, 'Sales', 0, 'GBP');
        $this->get('/command-center')->assertOk()->assertSee('Sales receipts down 25%')->assertSee('Operating expenses up 25%')->assertSee('25.00')->assertSee('3,425.00');
        $this->row(1, 'Sales');
        $this->row(-1, 'Payroll', 30);
        $this->get('/command-center')->assertViewHas('signals', []);
        $this->get('/command-center?currency=GBP')->assertViewHas('signals', []);
    }

    public function test_chat_is_scoped_clearable_and_read_only(): void
    {
        $this->row(-1250, 'Payroll');
        $ask = ['currency' => 'USD', 'action' => 'ask', 'question' => 'How profitable are we?'];
        $this->post('/command-center', $ask)->assertRedirect();
        $this->get('/command-center')->assertSee('30-day cash profit is USD -12.50')->assertSee('Margin unavailable.');
        $this->get('/command-center?currency=GBP')->assertDontSee('USD -12.50');
        $this->post('/command-center', ['question' => 'delete invoices'] + $ask);
        $this->get('/command-center')->assertSee('I could not match');
        $this->post('/command-center', ['action' => 'clear'] + $ask);
        $this->get('/command-center')->assertViewHas('history', []);
        $this->assertDatabaseCount('executive_actions', 0);
        Http::assertNothingSent();
    }

    public function test_ai_classifies_only_the_consented_question(): void
    {
        config(['services.openai.key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"intent":"runway"}']]]]])]);
        $ask = ['currency' => 'USD', 'action' => 'interpret', 'question' => 'When might cash run out?'];
        $this->post('/command-center', $ask)->assertSessionHasErrors('consent');
        Http::assertNothingSent();
        $this->post('/command-center', $ask + ['consent' => 1])->assertRedirect();
        $this->get('/command-center')->assertSee('Five-week cash runway estimate');
        Http::assertSent(fn (Request $request): bool => json_decode($request['input'], true) === ['question' => $ask['question'], 'options' => CommandCenter::QUESTIONS]);
        $this->assertDatabaseCount('workspace_ai_usage', 1);
        DB::table('workspaces')->update(['private_ai' => true]);
        $this->post('/command-center', $ask + ['consent' => 1])->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_actions_validate_dates_escape_titles_and_enforce_transitions(): void
    {
        $task = ['currency' => 'USD', 'action' => 'add', 'title' => '<b>Check costs</b>', 'due_on' => '2026-06-01'];
        $this->post('/command-center', ['due_on' => '2026-05-31'] + $task)->assertSessionHasErrors('due_on');
        $this->post('/command-center', $task)->assertRedirect();
        $this->get('/command-center')->assertSee($task['title'])->assertDontSee($task['title'], false);
        $change = ['task' => DB::table('executive_actions')->value('id'), 'action' => 'complete', 'currency' => 'USD'];
        $this->post('/command-center', ['currency' => 'GBP'] + $change)->assertNotFound();
        $this->post('/command-center', $change)->assertRedirect();
        $this->get('/command-center')->assertSee('Completed · Due');
        $this->post('/command-center', $change)->assertNotFound();
        $this->post('/command-center', ['action' => 'reopen'] + $change)->assertRedirect();
        $this->travel(1)->days();
        $this->get('/command-center')->assertSee('Overdue · Due');
    }

    public function test_another_owner_cannot_read_or_complete_actions(): void
    {
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'add', 'title' => 'Private review', 'due_on' => '2026-06-01'])->assertRedirect();
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/command-center')->assertOk()->assertDontSee('Private review');
        $this->post('/command-center', ['currency' => 'USD', 'action' => 'complete', 'task' => DB::table('executive_actions')->value('id')])->assertNotFound();
        $this->assertDatabaseHas('executive_actions', ['title' => 'Private review', 'completed_at' => null]);
    }
}
