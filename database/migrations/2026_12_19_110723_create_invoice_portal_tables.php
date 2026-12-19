<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_portals', function (Blueprint $table) {
            $table->foreignId('invoice_id')->primary()->constrained('workspace_invoices');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
        });
        Schema::create('invoice_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('workspace_invoices');
            $table->uuid('reference')->unique();
            $table->string('provider', 16);
            $table->string('provider_id')->nullable();
            $table->string('payment_id')->nullable();
            $table->string('status', 20);
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->timestamp('expires_at');
            $table->text('checkout_url')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_id']);
            $table->unique(['provider', 'payment_id']);
            $table->index(['invoice_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_checkouts');
        Schema::dropIfExists('invoice_portals');
    }
};
