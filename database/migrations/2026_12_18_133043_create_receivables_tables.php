<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'email']);
        });

        Schema::create('workspace_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('customer_id')->constrained('workspace_customers');
            $table->string('number', 50);
            $table->string('description');
            $table->date('issued_on');
            $table->date('due_on');
            $table->char('currency', 3);
            $table->unsignedBigInteger('total');
            $table->timestamps();
            $table->unique(['workspace_id', 'number']);
            $table->index(['workspace_id', 'due_on']);
        });

        Schema::create('workspace_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('workspace_invoices');
            $table->unsignedBigInteger('amount');
            $table->date('paid_on');
            $table->string('reference', 80);
            $table->timestamps();
            $table->unique(['invoice_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_payments');
        Schema::dropIfExists('workspace_invoices');
        Schema::dropIfExists('workspace_customers');
    }
};
