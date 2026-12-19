<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->unsignedTinyInteger('plan_limit')->default(6);
            $table->unsignedTinyInteger('discount_limit')->default(0);
            $table->unsignedSmallInteger('term_limit')->default(180);
        });
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('settlement_credit')->default(0);
            $table->unsignedBigInteger('active_plan_id')->nullable();
        });
        Schema::create('payment_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('workspace_invoices');
            $table->string('state', 16);
            $table->string('source', 24);
            $table->unsignedBigInteger('balance');
            $table->unsignedBigInteger('credit');
            $table->unsignedTinyInteger('discount');
            $table->unsignedTinyInteger('parts');
            $table->string('cadence', 12);
            $table->date('first_due');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'state']);
        });
    }

    public function down(): void
    {
        if (DB::table('payment_plans')->exists()) {
            throw new RuntimeException('Preserve payment agreements and settlement credits before rollback.');
        }
        Schema::dropIfExists('payment_plans');
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->dropColumn(['settlement_credit', 'active_plan_id']);
        });
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['plan_limit', 'discount_limit', 'term_limit']);
        });
    }
};
