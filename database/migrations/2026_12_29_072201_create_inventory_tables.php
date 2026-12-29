<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('sku', 40);
            $table->string('name');
            $table->string('kind', 10);
            $table->char('currency', 3);
            $table->bigInteger('price');
            $table->bigInteger('service_cost')->default(0);
            $table->integer('stock')->default(0);
            $table->integer('reorder_at')->default(0);
            $table->bigInteger('stock_value')->default(0);
            $table->unique(['workspace_id', 'sku']);
        });
        Schema::create('inventory_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('name');
            $table->string('email')->nullable();
        });
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('supplier_id')->constrained('inventory_suppliers');
            $table->string('reference', 50);
            $table->string('status')->default('ordered');
            $table->timestamps();
            $table->unique(['workspace_id', 'reference']);
        });
        Schema::create('inventory_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->foreignId('order_id')->nullable()->constrained('purchase_orders');
            $table->foreignId('invoice_id')->nullable()->constrained('workspace_invoices');
            $table->integer('quantity');
            $table->bigInteger('unit_price');
            $table->bigInteger('cost');
            $table->unique(['invoice_id', 'item_id']);
            $table->unique(['order_id', 'item_id']);
        });
    }

    public function down(): void
    {
        foreach (['inventory_lines', 'purchase_orders', 'inventory_suppliers', 'inventory_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
