<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->boolean('private_ai')->default(false);
            $table->boolean('strict_email')->default(false);
        });
        Schema::table('workspace_customers', function (Blueprint $table): void {
            $table->boolean('email_opt_in')->default(false);
        });
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->string('tax_type', 8)->default('none');
            $table->string('tax_mode', 12)->default('exclusive');
            $table->unsignedSmallInteger('tax_basis')->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->string('tax_id', 50)->nullable();
        });
        Schema::table('workspace_inbox', function (Blueprint $table): void {
            $table->timestamp('redacted_at')->nullable();
        });
        Schema::create('workspace_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->char('currency', 3);
            $table->char('base', 3);
            $table->decimal('rate', 18, 8);
            $table->date('effective_on');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency', 'base', 'effective_on'], 'workspace_fx_day');
        });
        Schema::create('consent_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('channel', 16);
            $table->char('destination', 64);
            $table->boolean('granted');
            $table->string('evidence', 160);
            $table->timestamp('created_at');
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('workspace_rates')->exists() || DB::table('workspace_inbox')->whereNotNull('redacted_at')->exists() || DB::table('consent_events')->exists() || DB::table('workspace_invoices')->where('tax_type', '!=', 'none')->exists() || DB::table('workspaces')->where('private_ai', true)->orWhere('strict_email', true)->exists()) {
            throw new RuntimeException('Preserve rates, tax records and privacy settings before rollback.');
        }
        Schema::dropIfExists('consent_events');
        Schema::table('workspace_inbox', function (Blueprint $table): void {
            $table->dropColumn('redacted_at');
        });
        Schema::dropIfExists('workspace_rates');
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->dropColumn(['tax_type', 'tax_mode', 'tax_basis', 'tax_amount', 'tax_id']);
        });
        Schema::table('workspace_customers', function (Blueprint $table): void {
            $table->dropColumn('email_opt_in');
        });
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['private_ai', 'strict_email']);
        });
    }
};
