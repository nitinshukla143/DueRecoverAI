<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChallengeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ChallengeDemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    public function test_search_status_and_currency_are_preserved_across_invoice_pages(): void
    {
        $invoice = (array) DB::table('workspace_invoices')->first();
        unset($invoice['id']);
        foreach (range(1, 17) as $index) {
            DB::table('workspace_invoices')->insert(['number' => 'BATCH-'.$index, 'currency' => $index === 17 ? 'EUR' : 'USD', 'due_on' => today()->subDay()->toDateString()] + $invoice);
        }
        $path = '/invoices?q=BATCH&status=overdue&currency=USD';
        $this->get($path)->assertOk()->assertSee('BATCH-16')->assertDontSee('BATCH-17')->assertSee('q=BATCH&amp;status=overdue&amp;currency=USD&amp;page=2', false);
        $this->get($path.'&page=2')->assertOk()->assertSee('BATCH-1')->assertDontSee('BATCH-16')->assertSee('Previous page');
        $this->get('/invoices?status=paid&q=BATCH')->assertSee('No matching invoices');
        $this->get('/invoices?status=partial')->assertSee('DR-105')->assertDontSee('BATCH-16');
        $this->get('/invoices?status=invalid')->assertSessionHasErrors('status');
    }

    public function test_customer_email_search_cannot_bypass_the_workspace_boundary(): void
    {
        $this->get('/customers?q=accounts0')->assertSee('Juniper Books')->assertDontSee('Blue Peak');
        $this->flushSession();
        $this->actingAs(User::factory()->create())->post('/onboarding', ['name' => 'Second', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en']);
        $this->get('/customers?q=accounts0')->assertDontSee('Juniper Books')->assertSee('No matching customers');
        $this->get('/invoices?q=Juniper')->assertDontSee('DR-105');
    }

    public function test_catalog_and_supplier_pagers_keep_independent_positions_and_stock_totals(): void
    {
        $scope = ['workspace_id' => DB::table('workspaces')->value('id')];
        foreach (range(10, 27) as $n) {
            DB::table('inventory_items')->insert($scope + ['name' => 'Item '.$n, 'kind' => 'product', 'sku' => 'P'.$n, 'currency' => 'USD', 'price' => 250, 'stock' => 1, 'stock_value' => 100]);
            DB::table('inventory_suppliers')->insert($scope + ['name' => 'Supplier '.$n]);
        }
        $this->get('/inventory?catalog_page=2&supplier_page=1')->assertOk()
            ->assertViewHas('catalogRows', fn ($rows) => $rows->count() === 3 && $rows->first()->sku === 'P25')
            ->assertViewHas('supplierRows', fn ($rows) => $rows->count() === 15)
            ->assertSee('catalog_page=2&amp;supplier_page=2', false)->assertSee('USD 18.00');
    }
}
