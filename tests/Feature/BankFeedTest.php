<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class BankFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        Http::preventStrayRequests();
        config(['services.truelayer' => ['id' => 'fixture', 'secret' => 'fixture-secret', 'live' => false], 'app.url' => 'https://example.test']);
    }

    public function test_callback_needs_current_single_use_consent(): void
    {
        $this->post('/bank/feeds/connect')->assertSessionHasErrors('consent');
        $this->get('/bank/feeds/callback?state=fake&code=fake')->assertForbidden();
        Http::assertNothingSent();
    }

    private function authorize(): string
    {
        $response = $this->post('/bank/feeds/connect', ['consent' => 1, 'starts_on' => today()->subDays(2)->toDateString(), 'currency' => 'USD', 'opening' => '1000.00']);
        $response->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertStringStartsWith('https://auth.truelayer-sandbox.com/', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame('accounts balance transactions offline_access', $params['scope']);

        return '/bank/feeds/callback?code=fictional&state='.$params['state'];
    }

    private function row(): array
    {
        return ['transaction_id' => 'unstable', 'normalised_provider_transaction_id' => 'bank-id', 'currency' => 'USD', 'amount' => 650, 'transaction_type' => 'CREDIT', 'description' => 'Receipt-1', 'timestamp' => today()->subDay()->toDateString().'T14:12:00Z'];
    }

    private function connect(): int
    {
        $url = $this->authorize();
        $this->get($url)->assertRedirect(route('feeds'))->assertSessionHasNoErrors();
        $this->get($url)->assertForbidden();
        $this->assertDatabaseHas('bank_feeds', ['state' => 'balanced', 'expected' => 165000, 'current' => 165000]);

        return DB::table('bank_feeds')->value('id');
    }

    private function scenario(): ResponseSequence
    {
        return Http::fakeSequence()
            ->push(['access_token' => 'private-access', 'refresh_token' => 'private-refresh', 'expires_in' => 3600])
            ->push(['results' => [['account_id' => 'account-id', 'currency' => 'USD']]])
            ->push(['results' => [$this->row()]])
            ->push(['results' => [['currency' => 'USD', 'current' => 1650, 'available' => 1680]]]);
    }

    public function test_encrypted_connection_reconciles_once_and_verifies_booked_cash(): void
    {
        $this->scenario()->push(['results' => [['transaction_id' => 'different'] + $this->row()]])->push(['results' => [['currency' => 'USD', 'current' => 1640.25]]]);
        $id = $this->connect();
        $this->assertStringNotContainsString('private-refresh', DB::table('bank_feeds')->value('credentials'));
        $this->post('/bank/feeds/'.$id, ['action' => 'sync'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bank_entries', 1);
        $this->assertDatabaseHas('bank_entries', ['state' => 'automatic']);
        $this->assertDatabaseHas('bank_feeds', ['state' => 'difference', 'expected' => 165000, 'current' => 164025]);
        $this->get('/bank/feeds')->assertOk()->assertSee('9.75')->assertDontSee('private-access');
        $this->assertDatabaseCount('workspace_payments', 5);
    }

    public function test_scheduled_refresh_and_notification_fetch_authoritative_data_only(): void
    {
        $task = (string) Str::uuid();
        $debit = ['normalised_provider_transaction_id' => 'other', 'description' => 'Bank fee', 'amount' => -5.75, 'transaction_type' => 'DEBIT'] + $this->row();
        $this->scenario()->push(['access_token' => 'rotated', 'refresh_token' => 'rotated-refresh'])
            ->push(['task_id' => $task], 202)->push(['results' => [$debit, $this->row()]])->push(['results' => [['currency' => 'USD', 'current' => 1644.25]]]);
        $this->connect();
        $this->artisan('bank:sync')->assertSuccessful();
        Http::assertSentCount(4);
        $this->travel(7)->hours();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->assertDatabaseHas('bank_feeds', ['state' => 'fetching', 'task' => $task]);
        $this->postJson('/webhooks/bank/truelayer', ['task_id' => (string) Str::uuid()])->assertNoContent();
        Http::assertSentCount(6);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/webhooks/bank/truelayer', ['task_id' => $task, 'results_uri' => 'https://invalid.example', 'results' => [['amount' => 1000000]]])->assertNoContent();
        }
        Http::assertSentCount(8);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.truelayer-sandbox.com/data/v1/results/'.$task && $request->hasHeader('Authorization', 'Bearer rotated'));
        $this->assertDatabaseCount('bank_entries', 2);
        $this->assertDatabaseHas('bank_feeds', ['state' => 'balanced', 'expected' => 164425, 'task' => null]);
    }

    public function test_conflicting_overlap_fails_atomically_and_preserves_balance(): void
    {
        $this->scenario()->push(['results' => [['normalised_provider_transaction_id' => 'new'] + $this->row(), ['amount' => 500] + $this->row()]])->push(['results' => [['currency' => 'USD', 'current' => 100]]]);
        $id = $this->connect();
        $this->post('/bank/feeds/'.$id, ['action' => 'sync']);
        $this->assertDatabaseCount('bank_entries', 1);
        $this->assertDatabaseHas('bank_feeds', ['state' => 'attention', 'current' => 165000]);
    }

    public function test_other_workspace_cannot_refresh_and_disconnection_stops_jobs(): void
    {
        $this->scenario();
        $id = $this->connect();
        $owner = User::firstOrFail();
        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->post('/onboarding', ['name' => 'Other', 'locale' => 'en', 'timezone' => 'UTC', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $this->get('/bank/feeds')->assertOk()->assertDontSee('FEED-');
        $this->post('/bank/feeds/'.$id, ['action' => 'sync'])->assertNotFound();
        $this->flushSession();
        $this->actingAs($owner);
        $this->post('/bank/feeds/'.$id, ['action' => 'disconnect'])->assertSessionHasErrors('confirm');
        $this->post('/bank/feeds/'.$id, ['action' => 'disconnect', 'confirm' => 1])->assertRedirect();
        $this->travel(8)->hours();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->assertDatabaseHas('bank_feeds', ['credentials' => null, 'state' => 'disconnected']);
        $this->assertDatabaseCount('bank_entries', 1);
        Http::assertSentCount(4);
    }

    public function test_missing_stable_identifier_rejects_batch(): void
    {
        $this->scenario()->push(['results' => [['normalised_provider_transaction_id' => null] + $this->row()]])->push(['results' => [['currency' => 'USD', 'current' => 0]]]);
        $id = $this->connect();
        $this->post('/bank/feeds/'.$id, ['action' => 'sync']);
        $this->assertDatabaseHas('bank_feeds', ['state' => 'attention', 'current' => 165000]);
    }

    public function test_live_credentials_disabled_outside_production_and_expired_state_fails(): void
    {
        $url = $this->authorize();
        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
        config(['services.truelayer.live' => true]);
        $this->post('/bank/feeds/connect', ['consent' => 1])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_polling_recovers_missing_callback_and_rejects_stale_notifications(): void
    {
        $task = (string) Str::uuid();
        $this->scenario()->push(['access_token' => 'rotated'])->push(['task_id' => $task], 202)->push([], 202)
            ->push(['results' => [$this->row()]])->push(['results' => [['currency' => 'USD', 'current' => 1650]]]);
        $this->connect();
        $this->travel(7)->hours();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->assertDatabaseHas('bank_feeds', ['state' => 'fetching']);
        $this->travel(5)->minutes();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->assertDatabaseHas('bank_feeds', ['state' => 'balanced', 'task' => null]);
        $this->postJson('/webhooks/bank/truelayer', ['task_id' => $task])->assertNoContent();
        Http::assertSentCount(9);
    }

    public function test_provider_login_is_scoped_and_manual_upload_cannot_use_feed_alias(): void
    {
        $this->assertStringContainsString('https://auth.truelayer-sandbox.com', $this->get('/bank/feeds')->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('truelayer', $this->get('/bank')->headers->get('Content-Security-Policy'));
        $csv = "transaction_id,reference,currency,amount,posted_on,fee,description\nB,Receipt-1,USD,650,".today()->toDateString().',,Example';
        $this->post('/bank', ['account' => 'feed-demo', 'file' => UploadedFile::fake()->createWithContent('file.csv', $csv)])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('bank_entries', 0);
    }

    public function test_revoked_provider_grant_preserves_prior_verified_snapshot(): void
    {
        $this->scenario()->push(['error' => 'invalid_grant'], 400);
        $this->connect();
        $this->travel(7)->hours();
        $this->artisan('bank:sync')->assertSuccessful();
        $this->assertDatabaseHas('bank_feeds', ['state' => 'expired', 'credentials' => null, 'expected' => 165000]);
        $this->assertDatabaseCount('bank_entries', 1);
        $this->travel(7)->hours();
        $this->artisan('bank:sync')->assertSuccessful();
        Http::assertSentCount(5);
    }
}
