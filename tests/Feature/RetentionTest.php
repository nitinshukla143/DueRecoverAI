<?php

namespace Tests\Feature;

use App\Jobs\SendRetention;
use App\Models\User;
use App\Services\Retention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class RetentionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['billing.retention.live' => true, 'mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        Mail::purge('smtp');
        $this->user = User::factory()->create();
        $this->actingAs($this->user)->post('/onboarding', ['name' => 'Design Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en']);
        $this->workspace = DB::table('workspaces')->value('id');
        $this->post('/billing/preferences', ['enabled' => 1])->assertSessionHasNoErrors();
    }

    public function test_midtrial_guide_runs_once_and_preserves_expiry_reminder(): void
    {
        $this->freezeTime();
        $this->user->forceFill(['trial_ends_at' => now()->addDays(7)])->save();
        $this->get('/billing')->assertOk()->assertSee('Free fits your current usage');
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('retention_notices', 1);
        $this->assertDatabaseHas('retention_notices', ['campaign' => 'midtrial', 'status' => 'sent']);
        $this->travel(4)->days();
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->assertDatabaseHas('retention_notices', ['campaign' => 'trial', 'status' => 'sent']);
    }

    public function test_midtrial_opt_out_and_quiet_window_prevent_delivery(): void
    {
        $this->freezeTime();
        $this->user->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('retention_notices', 0);
        $this->post('/billing/preferences', ['enabled' => 0])->assertSessionHasNoErrors();
        $this->user->forceFill(['trial_ends_at' => now()->addDays(7)])->save();
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('retention_notices', 0);
    }

    public function test_usage_fit_avoids_unnecessary_upgrades_and_agency_plans(): void
    {
        $usage = ['customers' => 4, 'invoices' => 1, 'ai' => 0];
        $this->assertSame('starter', Retention::fit('free', $usage, false));
        $this->assertNull(Retention::fit('starter', $usage, false));
        $this->assertNull(Retention::fit('reseller', $usage, false));
        $this->assertNull(Retention::fit('business', array_replace($usage, ['ai' => 2000]), false));
    }

    public function test_trial_reminder_requires_consent_and_tracks_explicit_owner_reviews(): void
    {
        $this->user->forceFill(['trial_ends_at' => now()->addDays(2)])->save();
        $this->artisan('retention:dispatch --preview')->expectsOutput('1 eligible notices')->assertSuccessful();
        $this->assertDatabaseCount('retention_notices', 0);
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->artisan('retention:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('retention_notices', 1);
        $notice = DB::table('retention_notices')->first();
        $this->assertSame('sent', $notice->status);
        $url = route('retention.open', $notice->reference);
        $this->assertCount(1, Mail::mailer('smtp')->getSymfonyTransport()->messages());
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($this->user)->get($url)->assertOk();
        $this->assertNull(DB::table('retention_notices')->value('reviewed_at'));
        $this->post($url, ['action' => 'review'])->assertRedirect(route('billing'));
        $this->assertNotNull(DB::table('retention_notices')->value('reviewed_at'));
        $this->post($url, ['action' => 'stop'])->assertRedirect();
        $this->assertNull(DB::table('workspaces')->value('retention_opted_at'));
    }

    public function test_queue_rechecks_opt_out_and_verified_email(): void
    {
        Queue::fake();
        $this->user->forceFill(['trial_ends_at' => now()->addDay()])->save();
        $service = app(Retention::class);
        config(['billing.retention.live' => false]);
        $this->assertSame(0, $service->run(false));
        config(['billing.retention.live' => true]);
        $this->assertSame(1, $service->run(false));
        $this->post('/billing/preferences', ['enabled' => 0]);
        (new SendRetention(DB::table('retention_notices')->value('reference')))->handle($service);
        $this->assertDatabaseHas('retention_notices', ['status' => 'skipped']);
        $this->user->update(['email' => 'changed@example.test']);
        $this->post('/billing/preferences', ['enabled' => 1])->assertSessionHasErrors('email');
        $this->assertCount(0, Mail::mailer('smtp')->getSymfonyTransport()->messages());
    }

    public function test_successful_payment_suppresses_failure_and_expired_access_qualifies_for_winback(): void
    {
        $service = app(Retention::class);
        $id = DB::table('workspace_subscriptions')->insertGetId(['workspace_id' => $this->workspace, 'provider' => 'stripe', 'reference' => Str::uuid(), 'plan' => 'starter', 'price_id' => 'price_test', 'status' => 'active', 'paid_until' => now()->subDays(8), 'expires_at' => now()]);
        foreach (['failed' => 3, 'paid' => 2] as $type => $hours) {
            DB::table('workspace_billing_events')->insert(['provider' => 'stripe', 'subscription_id' => $id, 'event_id' => $type, 'type' => $type, 'occurred_at' => now()->subHours($hours)]);
            $this->assertSame($type === 'failed' ? 'failed' : null, $service->candidate($this->workspace)?->campaign);
        }
        DB::table('workspace_subscriptions')->where('id', $id)->update(['status' => 'ended']);
        $this->assertSame('winback', $service->candidate($this->workspace)->campaign);
        $this->travel(8)->days();
        $this->assertNull($service->candidate($this->workspace));
    }
}
