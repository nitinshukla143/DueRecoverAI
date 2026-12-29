<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InvoiceImport;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoiceAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/invoice-automation';

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'];

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 1, 31)->startOfDay());
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->post('/customers', ['name' => 'Buyer', 'email' => 'buyer@example.test']);
        $this->customer = DB::table('workspace_customers')->value('id');
    }

    private function template(array $options = []): int
    {
        $this->post(self::URL, $options + ['action' => 'create', 'customer_id' => $this->customer, 'name' => 'Design', 'description' => 'Design services', 'amount' => '100', 'currency' => 'USD', 'start_on' => '2026-01-31', 'monthly' => 1, 'terms' => 14, 'early_days' => 5, 'grace' => 2, 'agreed' => 1])->assertSessionHasNoErrors();

        return DB::table('invoice_templates')->value('id');
    }

    private function process(): void
    {
        $this->artisan('invoices:automate')->assertSuccessful();
    }

    public function test_month_end_schedule_stays_anchored_and_does_not_duplicate(): void
    {
        $id = $this->template();
        $this->process();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 1);
        $this->assertDatabaseHas('invoice_templates', ['next_on' => '2026-02-28']);
        $this->travel(28)->days();
        $this->process();
        $this->assertDatabaseHas('invoice_templates', ['next_on' => '2026-03-31']);
        $this->assertDatabaseCount('workspace_invoices', 2);
        $this->post(self::URL, ['action' => 'pause', 'template' => $id])->assertRedirect();
        $this->travel(31)->days();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 2);
    }

    public function test_early_settlement_uses_credit_without_inflating_receipts(): void
    {
        $this->template(['discount' => '10', 'fee' => '5']);
        $this->process();
        $id = DB::table('workspace_invoices')->value('id');
        $this->post("/invoices/$id/payments", ['reference' => 'A', 'amount' => '90', 'paid_on' => '2026-01-31'])->assertSessionHasNoErrors();
        $this->get(self::URL)->assertOk()->assertSee('90%');
        $this->get(self::URL.'/report')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('workspace_payments', ['amount' => 9000]);
        $this->assertDatabaseHas('workspace_invoices', ['settlement_credit' => 1000]);
        $this->travel(18)->days();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 1);
    }

    public function test_late_fee_waits_for_grace_and_dispute_resolution_and_runs_once(): void
    {
        $this->template(['fee' => '5', 'discount' => '10']);
        $this->process();
        $invoice = DB::table('workspace_invoices')->first();
        $this->travel(16)->days();
        $this->post("/invoices/$invoice->id/payments", ['reference' => 'Late', 'amount' => '90', 'paid_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 1);
        $this->post("/invoices/$invoice->id/portal");
        $this->post(session('portal_link_'.$invoice->id).'/reply', ['kind' => 'dispute', 'body' => 'Check the amount'])->assertSessionHasNoErrors();
        $this->travel(1)->day();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 1);
        DB::table('workspace_recovery')->where('invoice_id', $invoice->id)->update(['state' => 'dismissed']);
        $this->process();
        $this->process();
        $this->assertDatabaseHas('workspace_invoices', ['fee_for' => $invoice->id, 'total' => 500]);
        $this->assertDatabaseCount('workspace_invoices', 2);
    }

    public function test_limits_block_generation_and_monthly_snapshot_is_private(): void
    {
        $template = $this->template();
        $policy = ['customer_id' => $this->customer, 'action' => 'policy', 'currency' => 'USD', 'statements' => 1];
        $this->post(self::URL, $policy + ['credit_limit' => '99'])->assertSessionHasNoErrors();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 0);
        $this->get(self::URL)->assertOk()->assertSee('Customer credit limit exceeded');
        $this->post(self::URL, $policy + ['credit_limit' => '100'])->assertSessionHasNoErrors();
        $this->process();
        $this->process();
        $this->assertDatabaseCount('monthly_statements', 1);
        $row = DB::table('monthly_statements')->first();
        $this->assertStringNotContainsString('AUTO-', $row->snapshot);
        $url = self::URL.'/statements/'.$row->id;
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', self::BUSINESS);
        $this->get($url)->assertNotFound();
        $this->post(self::URL, ['action' => 'pause', 'template' => $template])->assertNotFound();
        $this->post(self::URL, $policy + ['credit_limit' => '1'])->assertSessionHasErrors('customer_id');
    }

    public function test_manual_issuance_is_idempotent_and_waived_fees_do_not_reappear(): void
    {
        $id = $this->template(['monthly' => 0, 'fee' => '10']);
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 0);
        foreach ([1, 2] as $attempt) {
            $this->post(self::URL, ['action' => 'issue', 'template' => $id])->assertSessionHasNoErrors();
        }
        $invoice = DB::table('workspace_invoices')->value('id');
        $this->post(self::URL, ['action' => 'waive', 'invoice' => $invoice])->assertRedirect();
        $this->travel(20)->days();
        $this->process();
        $this->assertDatabaseCount('workspace_invoices', 1);
    }

    public function test_import_checks_the_combined_batch_against_the_limit(): void
    {
        $this->post(self::URL, ['customer_id' => $this->customer, 'action' => 'policy', 'currency' => 'USD', 'credit_limit' => '100'])->assertSessionHasNoErrors();
        $row = ['customer' => 'Buyer', 'email' => 'buyer@example.test', 'issued_on' => '2026-01-31', 'due_on' => '2026-02-02', 'description' => 'Work', 'amount' => '60'];
        $this->expectException(ValidationException::class);
        app(InvoiceImport::class)->process([['number' => 'X1'] + $row, ['number' => 'X2'] + $row], app(Ledger::class), false);
    }
}
