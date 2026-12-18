<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_query_budget_for_one_hundred_invoices(): void
    {
        config(['billing.plans.free.invoices' => 100]);
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Studio', 'locale' => 'en', 'currency' => 'USD', 'timezone' => 'UTC']);
        $csv = "customer,email,number,description,issued_on,due_on,amount\n";
        foreach (range(1, 100) as $i) {
            $csv .= "Acme,acme@example.test,INV-$i,Design,2025-01-01,2025-02-01,50.25\n";
        }
        DB::enableQueryLog();
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('bulk.csv', $csv)])->assertSessionHasNoErrors();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertDatabaseCount('workspace_invoices', 100);
        $this->assertDatabaseCount('workspace_customers', 1);
        $this->assertLessThanOrEqual(20, $queries);
    }

    public function test_login_protects_sensitive_navigation(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy')->assertHeaderMissing('Strict-Transport-Security')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_preflight_fails_outside_production(): void
    {
        $this->artisan('app:production-check')->expectsOutput('FAIL Production mode without debug')->assertFailed();
    }

    public function test_demo_is_usable_and_refuses_a_second_seed(): void
    {
        $this->seed(ChallengeDemoSeeder::class);
        $this->assertDatabaseCount('workspace_invoices', 9);
        $this->assertDatabaseCount('workspace_payments', 5);
        $this->assertDatabaseCount('workspace_recovery', 2);
        $this->actingAs(User::firstOrFail())->get('/dashboard')->assertOk()->assertSee('Harbor Design Studio')
            ->assertSee('51.9% overdue')->assertSee('1 dispute flag')->assertSee('aria-current="page"', false);
        $this->get('/analytics')->assertOk();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Use an empty isolated demo database.');
        $this->seed(ChallengeDemoSeeder::class);
    }

    public function test_over_quota_batch_cannot_create_any_contacts_or_invoices(): void
    {
        config(['billing.plans.free.invoices' => 1]);
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Studio', 'locale' => 'en', 'currency' => 'USD', 'timezone' => 'UTC']);
        $csv = "customer,email,number,description,issued_on,due_on,amount\n";
        foreach (['A', 'B'] as $number) {
            $csv .= "Acme,acme@example.test,$number,Design,2025-01-01,2025-02-01,50.25\n";
        }
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('bulk.csv', $csv)])->assertSessionHasErrors('plan');
        $this->assertDatabaseCount('workspace_invoices', 0);
        $this->assertDatabaseCount('workspace_customers', 0);
    }
}
