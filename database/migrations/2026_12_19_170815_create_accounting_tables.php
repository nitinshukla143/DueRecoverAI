<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('provider', 20);
            $table->char('identity', 64);
            $table->char('seed_hash', 64)->nullable();
            $table->text('refresh')->nullable();
            $table->unsignedInteger('page')->default(1);
            $table->unique(['workspace_id', 'provider', 'identity'], 'accounting_identity');
        });
        Schema::create('accounting_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('accounting_sources');
            $table->char('remote_key', 64);
            $table->foreignId('invoice_id')->unique()->constrained('workspace_invoices');
            $table->unique(['source_id', 'remote_key']);
        });
        Schema::create('accounting_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('accounting_sources');
            $table->unsignedInteger('page');
            $table->unsignedInteger('invoices');
            $table->unsignedInteger('receipts');
            $table->unsignedInteger('checked');
            $table->text('issues');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_runs');
        Schema::dropIfExists('accounting_links');
        Schema::dropIfExists('accounting_sources');
    }
};
