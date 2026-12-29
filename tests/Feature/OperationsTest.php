<?php

namespace Tests\Feature;

use App\Jobs\BuildAnalyticsExport;
use App\Jobs\DeliverReminder;
use App\Jobs\PlaceVoiceCall;
use App\Jobs\WorkerHeartbeat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private const Business = ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'];

    private const Filters = ['currency' => 'USD', 'months' => 3, 'days' => 30];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        config(['operations.priority' => false, 'operations.backups.enabled' => false, 'operations.cache_seconds' => 0]);
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->post('/invoices', ['new_name' => 'Client', 'new_email' => 'client@example.test', 'number' => 'INV-01', 'description' => 'Services', 'amount' => '99.00', 'issued_on' => '2025-01-01', 'due_on' => '2025-02-01'])->assertSessionHasNoErrors();
    }

    public function test_private_exports_expire_and_are_pruned(): void
    {
        foreach (['pdf' => '%PDF-', 'xlsx' => 'PK'] as $format => $prefix) {
            $this->post('/analytics/reports', self::Filters + ['format' => $format])->assertSessionHasNoErrors();
            $report = DB::table('analytics_exports')->where('format', $format)->first();
            $this->assertSame('ready', $report->status);
            $url = route('analytics.download', $report->reference);
            $this->assertStringStartsWith($prefix, $this->get($url)->assertOk()->assertDownload('receivables-USD.'.$format)->streamedContent());
        }
        $this->get('/analytics')->assertSee('Download PDF');
        $this->travel(25)->hours();
        $this->get($url)->assertNotFound();
        $this->artisan('reports:prune')->assertSuccessful();
        $this->assertDatabaseCount('analytics_exports', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles('reports'));
    }

    public function test_export_is_scoped_and_cannot_be_read_by_a_second_owner(): void
    {
        $this->post('/analytics/reports', ['currency' => 'INR', 'format' => 'pdf'] + self::Filters)->assertSessionHasErrors('currency');
        $this->post('/analytics/reports', ['format' => 'pdf'] + self::Filters)->assertSessionHasNoErrors();
        $ref = DB::table('analytics_exports')->value('reference');
        $this->actingAs(User::factory()->create())->post('/onboarding', self::Business);
        $this->get(route('analytics.download', $ref))->assertNotFound();
        $this->get('/analytics')->assertDontSee($ref);
    }

    public function test_database_worker_builds_a_report_and_preserves_the_process_locale(): void
    {
        config(['operations.priority' => true, 'queue.default' => 'database']);
        $this->post('/analytics/reports', ['format' => 'pdf'] + self::Filters)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jobs', ['queue' => 'reports']);
        app()->setLocale('fr');
        $this->artisan('queue:work database --queue=reports --once --tries=1 --no-interaction')->assertSuccessful();
        $this->assertDatabaseHas('analytics_exports', ['status' => 'ready']);
        $this->assertSame('fr', app()->getLocale());
    }

    public function test_priority_queues_are_optional_and_export_backlog_is_limited(): void
    {
        $this->assertNull((new DeliverReminder(1))->queue);
        Queue::fake();
        config(['operations.priority' => true]);
        $this->assertSame('urgent', (new PlaceVoiceCall(1))->queue);
        $this->assertSame('urgent', (new DeliverReminder(1))->queue);
        foreach (['pdf', 'xlsx'] as $format) {
            $this->post('/analytics/reports', ['format' => $format] + self::Filters)->assertSessionHasNoErrors();
        }
        Queue::assertPushedOn('reports', BuildAnalyticsExport::class);
        $this->post('/analytics/reports', ['format' => 'pdf'] + self::Filters)->assertSessionHasErrors('report');
        $this->assertDatabaseCount('analytics_exports', 2);
    }

    public function test_monitor_reports_stale_workers_and_missing_backup_configuration(): void
    {
        config(['operations.priority' => true, 'queue.default' => 'database']);
        $this->artisan('app:monitor-operations')->assertFailed();
        Cache::put('operations:reminders', now()->timestamp, 3600);
        foreach (['urgent', 'default', 'reports'] as $lane) {
            (new WorkerHeartbeat($lane, now()->timestamp))->handle();
        }
        $this->artisan('app:monitor-operations')->assertSuccessful();
        $this->travel(16)->minutes();
        $this->artisan('app:monitor-operations')->assertFailed();
        $this->artisan('app:backup-database')->assertFailed();
        config(['operations.backups.enabled' => true, 'operations.backups.credentials' => null]);
        $this->artisan('app:backup-database')->assertFailed();
    }

    public function test_admin_cache_expires_without_caching_live_workspace_balances(): void
    {
        config(['operations.cache_seconds' => 60, 'billing.admins' => [(string) auth()->id()]]);
        $this->get('/admin')->assertOk();
        $this->assertTrue(Cache::has('admin:revenue:v1'));
        $this->assertTrue(Cache::has('admin:activation:v1'));
        $this->travel(61)->seconds();
        $this->assertFalse(Cache::has('admin:revenue:v1'));
        $this->assertFalse(Cache::has('admin:activation:v1'));
    }
}
