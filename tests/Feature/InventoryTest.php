<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private int $product;

    private array $sale;

    private array $purchase;

    private function onboard(): void
    {
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'])->assertSessionHasNoErrors();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->onboard();
        $this->post('/customers', ['name' => 'Buyer', 'email' => 'buyer@example.test']);
        $this->post('/inventory', ['action' => 'supplier', 'name' => 'Wholesaler'])->assertSessionHasNoErrors();
        $this->post('/inventory', ['action' => 'item', 'kind' => 'product', 'sku' => 'T-1', 'name' => 'Tray', 'price' => '10', 'reorder_at' => 1])->assertSessionHasNoErrors();
        $this->product = DB::table('inventory_items')->value('id');
        $this->purchase = ['action' => 'purchase', 'number' => 'PO1', 'supplier_id' => DB::table('inventory_suppliers')->value('id'), 'lines' => [['item_id' => $this->product, 'quantity' => 2, 'price' => '3.01']]];
        $this->sale = ['action' => 'invoice', 'prices' => [$this->product => '10'], 'number' => 'INV1', 'customer_id' => DB::table('workspace_customers')->value('id'), 'due_on' => now()->addWeek()->toDateString(), 'lines' => [['item_id' => $this->product, 'quantity' => 2]]];
    }

    private function order(array $overrides = []): array
    {
        $this->post('/inventory', $overrides + $this->purchase)->assertSessionHasNoErrors();

        return ['action' => 'receive', 'order_id' => DB::table('purchase_orders')->max('id')];
    }

    public function test_weighted_cost_and_service_invoice_reach_portal_without_disclosing_cost_or_recording_cash(): void
    {
        $this->get('/dashboard')->assertSee('Review inventory');
        $receive = $this->order();
        $this->get('/inventory')->assertOk()->assertSee('PO1')->assertSee('Receive all stock');
        $this->assertDatabaseHas('inventory_items', ['stock' => 0]);
        $this->post('/inventory', $receive)->assertSessionHasNoErrors();
        $this->post('/inventory', $receive)->assertSessionHasErrors('order');
        $this->post('/inventory', $this->order(['number' => 'PO2', 'lines' => [['item_id' => $this->product, 'quantity' => 1, 'price' => '6']]]))->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertDontSee('Review inventory');
        $this->post('/inventory', ['action' => 'item', 'kind' => 'service', 'sku' => 'S1', 'name' => 'Assembly', 'price' => '5', 'cost' => '2'])->assertSessionHasNoErrors();
        $this->sale['prices'][DB::table('inventory_items')->max('id')] = '5';
        $this->sale['lines'][] = ['item_id' => DB::table('inventory_items')->max('id'), 'quantity' => 1];
        $this->sale['lines'][] = ['item_id' => null, 'quantity' => null];
        $this->post('/inventory', $this->sale)->assertSessionHasNoErrors();
        $id = DB::table('workspace_invoices')->value('id');
        $this->assertDatabaseHas('workspace_invoices', ['total' => 2500]);
        $this->assertDatabaseCount('workspace_payments', 0);
        $this->assertDatabaseHas('inventory_items', ['stock' => 1, 'stock_value' => 401]);
        $this->assertDatabaseHas('inventory_items', ['kind' => 'service', 'stock' => 0]);
        $this->get('/inventory')->assertOk()->assertSee('USD 14.99')->assertSee('60.0%');
        $this->get("/invoices/$id")->assertOk()->assertSee('Assembly');
        $this->get("/invoices/$id/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post("/invoices/$id/portal")->assertSessionHas("portal_link_$id");
        $this->get(session("portal_link_$id"))->assertOk()->assertSee('Assembly')->assertSee('Tray')->assertDontSee('Wholesaler')->assertDontSee('8.01');
        $this->put("/invoices/$id", [])->assertSessionHasErrors('invoice');
    }

    public function test_cancelled_orders_and_invalid_sales_cannot_change_stock(): void
    {
        $receive = $this->order();
        $this->post('/inventory', ['action' => 'cancel'] + $receive)->assertSessionHasNoErrors();
        $this->post('/inventory', $receive)->assertSessionHasErrors('order');
        $this->post('/inventory', $this->sale)->assertSessionHasErrors('stock');
        $this->post('/inventory', $this->order(['number' => 'PO2']))->assertSessionHasNoErrors();
        $this->post('/inventory', ['number' => 'bad number'] + $this->sale)->assertSessionHasErrors('number');
        $this->post('/inventory', ['lines' => array_merge($this->sale['lines'], $this->sale['lines'])] + $this->sale)->assertSessionHasErrors('lines');
        $this->assertDatabaseHas('inventory_items', ['stock' => 2, 'stock_value' => 602]);
        $this->assertDatabaseCount('workspace_invoices', 0);
    }

    public function test_price_changes_require_review_and_supplier_contacts_can_be_updated(): void
    {
        $this->post('/inventory', $this->order())->assertSessionHasNoErrors();
        $this->post('/inventory', ['action' => 'supplier', 'supplier_id' => $this->purchase['supplier_id'], 'name' => 'Revised'])->assertSessionHasNoErrors();
        $this->post('/inventory', ['action' => 'pricing', 'item_id' => $this->product, 'price' => '15', 'reorder_at' => 3])->assertSessionHasNoErrors();
        $this->get('/inventory')->assertSee('Revised')->assertSee('USD 15.00');
        $this->post('/inventory', $this->sale)->assertSessionHasErrors('price');
        $this->assertDatabaseHas('inventory_items', ['stock' => 2]);
    }

    public function test_another_owner_cannot_view_or_move_stock(): void
    {
        $receive = $this->order();
        $this->onboard();
        $this->get('/inventory')->assertOk()->assertDontSee('Tray')->assertDontSee('PO1');
        $this->post('/inventory', $receive)->assertNotFound();
        $this->post('/inventory', $this->sale)->assertNotFound();
        $this->post('/inventory', $this->purchase)->assertNotFound();
    }
}
