<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_invoice_links', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('workspace_invoices')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('workspace_customers')->cascadeOnDelete();
            $table->char('token_hash', 64);
            $table->timestamp('created_at');
            $table->primary(['user_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_links');
    }
};
