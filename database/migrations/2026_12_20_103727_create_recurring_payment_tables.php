<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_mandates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained('agency_contracts');
            $table->foreignId('customer_id')->constrained('workspace_customers');
            $table->uuid('reference')->unique();
            $table->string('provider', 16);
            $table->string('state', 16);
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedTinyInteger('billing_day');
            $table->unsignedTinyInteger('terms');
            $table->string('stripe_customer')->nullable()->unique();
            $table->string('payment_method')->nullable();
            $table->string('setup_id')->nullable()->unique();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['contract_id', 'state']);
        });
        Schema::create('recurring_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mandate_id')->constrained('payment_mandates');
            $table->foreignId('invoice_id')->unique()->constrained('workspace_invoices');
            $table->uuid('reference')->unique();
            $table->string('intent')->nullable()->unique();
            $table->string('failure_id')->nullable();
            $table->string('state', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_at')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_at']);
        });
        Schema::create('recurring_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 16);
            $table->string('event_id', 140);
            $table->string('type', 100);
            $table->timestamp('created_at');
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('payment_mandates')->exists() || DB::table('recurring_events')->exists()) {
            throw new RuntimeException('Preserve recurring payment history before rollback.');
        }
        Schema::dropIfExists('recurring_events');
        Schema::dropIfExists('recurring_charges');
        Schema::dropIfExists('payment_mandates');
    }
};
