<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BooksTest extends TestCase
{
    use RefreshDatabase;

    private const ENTRY = ['kind' => 'journal', 'reference' => 'OPEN', 'posted_on' => '2025-01-01', 'currency' => 'USD', 'amount' => '20', 'debit' => 'Cash', 'credit' => 'Capital'];

    private const CLOSE = ['kind' => 'close', 'year' => 2025, 'currency' => 'USD', 'confirm' => 1];

    private function owner(): void
    {
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'])->assertSessionHasNoErrors();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2026, 6, 3)->startOfDay());
        $this->owner();
    }

    private function invoice(): void
    {
        $this->post('/invoices', ['number' => 'BILL1', 'new_name' => 'Buyer', 'new_email' => 'buyer@example.test', 'description' => 'Consulting', 'issued_on' => '2025-01-01', 'due_on' => '2025-02-01', 'amount' => '100', 'tax_type' => 'VAT', 'tax_rate' => '10', 'tax_mode' => 'exclusive'])->assertSessionHasNoErrors();
    }

    public function test_tax_and_partial_receipts_balance_and_prior_profit_carries_forward(): void
    {
        $this->invoice();
        $id = DB::table('workspace_invoices')->value('id');
        $this->post("/invoices/$id/payments", ['reference' => 'bank', 'paid_on' => '2025-01-05', 'amount' => '30'])->assertSessionHasNoErrors();
        $this->post('/books', ['debit' => 'Input VAT', 'credit' => 'Cash', 'amount' => '2'] + self::ENTRY)->assertSessionHasNoErrors();
        $report = $this->get('/books?year=2025')->assertOk()->assertSee('VAT · Output 10.00')->assertSee('Net 8.00')->viewData('statement');
        $this->assertSame(8000, $report['balances']['Receivables']);
        $this->assertSame(2800, $report['balances']['Cash']);
        $this->assertSame(10000, $report['profit']);
        $this->assertSame(11000, $report['assets']);
        $this->assertSame(1000, $report['liabilities']);
        $this->assertSame(0, array_sum($report['balances']));
        $this->assertSame(-10000, $this->get('/books')->viewData('statement')['balances']['Retained earnings']);
        $this->get('/books?currency=EUR&year=2025')->assertDontSee('BILL1');
    }

    public function test_close_freezes_report_and_flags_late_source_changes(): void
    {
        $this->post('/books', ['credit' => 'Cash'] + self::ENTRY)->assertSessionHasErrors('credit');
        $this->post('/books', self::ENTRY)->assertSessionHasNoErrors();
        $this->post('/books', self::ENTRY)->assertSessionHasErrors('reference');
        $this->post('/books', ['year' => 2026] + self::CLOSE)->assertSessionHasErrors('year');
        $this->post('/books', self::CLOSE)->assertSessionHasNoErrors();
        $this->post('/books', self::CLOSE)->assertSessionHasErrors('year');
        $this->post('/books', ['reference' => 'late'] + self::ENTRY)->assertSessionHasErrors('year');
        $this->get('/books?year=2024')->assertSee('Posting locked');
        $this->get('/books?year=2025')->assertSee('Frozen statements')->assertDontSee('Earlier records changed');
        $this->invoice();
        $this->get('/books?year=2025')->assertSee('Earlier records changed')->assertDontSee('BILL1')->assertSee('OPEN');
        $this->assertDatabaseCount('book_closes', 1);
    }

    private function receive(string $number, string $price): int
    {
        $this->post('/inventory', ['action' => 'purchase', 'number' => $number, 'supplier_id' => DB::table('inventory_suppliers')->value('id'), 'lines' => [['item_id' => DB::table('inventory_items')->value('id'), 'quantity' => 2, 'price' => $price]]])->assertSessionHasNoErrors();
        $id = DB::table('purchase_orders')->max('id');
        $this->post('/inventory', ['action' => 'receive', 'order_id' => $id])->assertSessionHasNoErrors();

        return $id;
    }

    public function test_returns_and_partial_payments_preserve_weighted_cost_and_reject_overpayment_and_other_owners(): void
    {
        $this->post('/inventory', ['action' => 'supplier', 'name' => 'Supplier'])->assertSessionHasNoErrors();
        $this->post('/inventory', ['action' => 'item', 'name' => 'Tray', 'sku' => 'TR', 'price' => '20', 'kind' => 'product'])->assertSessionHasNoErrors();
        $id = $this->receive('A1', '10');
        $this->receive('A2', '6');
        $base = ['order_id' => $id, 'currency' => 'USD', 'posted_on' => '2026-06-03'];
        $return = ['kind' => 'return', 'line_id' => DB::table('inventory_lines')->where('order_id', $id)->value('id'), 'quantity' => 1, 'reference' => 'CN1'] + $base;
        $this->post('/books', ['quantity' => 3] + $return)->assertSessionHasErrors('quantity');
        $this->post('/books', $return)->assertSessionHasNoErrors();
        $payment = ['kind' => 'payment', 'amount' => '5', 'reference' => 'PAY'] + $base;
        $this->post('/books', $payment)->assertSessionHasNoErrors();
        $this->post('/books', ['reference' => 'TOO', 'amount' => '6'] + $payment)->assertSessionHasErrors('amount');
        $this->post('/books', ['reference' => 'CN2'] + $return)->assertSessionHasErrors('amount');
        $this->assertDatabaseHas('inventory_items', ['stock' => 3, 'stock_value' => 2400]);
        $report = $this->get('/books')->assertOk()->assertSee('Due 5.00')->assertSee('Credit note')->viewData('statement');
        $this->assertSame(2400, $report['balances']['Inventory']);
        $this->assertSame(-1700, $report['balances']['Payables']);
        $this->assertSame(-200, $report['balances']['Purchase variance']);
        $this->assertSame(0, array_sum($report['balances']));
        $this->owner();
        $this->get('/books')->assertDontSee('CN1');
        $this->post('/books', $payment)->assertNotFound();
        $this->post('/books', $return)->assertNotFound();
        $this->assertDatabaseCount('book_entries', 2);
    }
}
