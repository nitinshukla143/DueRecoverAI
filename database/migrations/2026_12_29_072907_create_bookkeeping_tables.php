<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->char('currency', 3);
            $table->date('posted_on');
            $table->string('reference', 60);
            $table->string('kind', 16);
            $table->string('debit', 40);
            $table->string('credit', 40);
            $table->bigInteger('amount');
            $table->foreignId('order_id')->nullable()->constrained('purchase_orders');
            $table->foreignId('line_id')->nullable()->constrained('inventory_lines');
            $table->integer('quantity')->default(0);
            $table->bigInteger('stock_cost')->default(0);
            $table->unique(['workspace_id', 'reference']);
            $table->index(['workspace_id', 'currency', 'posted_on']);
        });
        Schema::create('book_closes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->char('currency', 3);
            $table->integer('year');
            $table->longText('snapshot');
            $table->timestamp('closed_at');
            $table->unique(['workspace_id', 'currency', 'year']);
        });
    }

    public function down(): void
    {
        if (DB::table('book_entries')->exists() || DB::table('book_closes')->exists()) {
            throw new RuntimeException('Archive and clear posted books before rollback.');
        }
        Schema::dropIfExists('book_closes');
        Schema::dropIfExists('book_entries');
    }
};
