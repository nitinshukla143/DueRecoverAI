<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'workspace_customers' => ['workspace_id', 'name', 'id'],
        'inventory_items' => ['workspace_id', 'name', 'id'],
        'inventory_suppliers' => ['workspace_id', 'name', 'id'],
        'purchase_orders' => ['workspace_id', 'status', 'id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns): void {
                $table->index($columns);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns): void {
                if ($table->getTable() === 'inventory_suppliers' && Schema::getConnection()->getDriverName() === 'mysql' && ! Schema::hasIndex('inventory_suppliers', ['workspace_id'])) {
                    $table->index('workspace_id', 'inventory_suppliers_workspace_id_foreign');
                }
                $table->dropIndex($columns);
            });
        }
    }
};
