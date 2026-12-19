<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_brands', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->primary()->constrained('workspaces')->cascadeOnDelete();
            $table->mediumText('logo')->nullable();
            $table->string('tagline', 100)->nullable();
            $table->string('footer', 240)->nullable();
            $table->timestamps();
        });
        Schema::create('agency_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_id')->constrained('workspaces');
            $table->foreignId('business_id')->unique()->constrained('workspaces');
            $table->foreignId('customer_id')->constrained('workspace_customers');
            $table->unsignedBigInteger('fee');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('basis');
            $table->string('reseller', 64);
            $table->unsignedTinyInteger('billing_day');
            $table->unsignedTinyInteger('terms');
            $table->date('next_on');
            $table->boolean('enabled')->default(true);
            $table->string('issue')->nullable();
            $table->timestamps();
            $table->index(['enabled', 'next_on']);
        });
        Schema::create('agency_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained('agency_contracts');
            $table->foreignId('invoice_id')->unique()->constrained('workspace_invoices');
            $table->char('period', 7);
            $table->unique(['contract_id', 'period']);
            $table->unsignedSmallInteger('basis');
            $table->string('reseller', 64);
            $table->timestamps();
        });
        Schema::create('agency_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cycle_id')->constrained('agency_cycles');
            $table->foreignId('approved_by')->constrained('users');
            $table->uuid('reference')->unique();
            $table->unsignedBigInteger('amount');
            $table->string('method', 16);
            $table->string('state', 16);
            $table->string('provider_id')->nullable()->unique();
            $table->string('destination')->nullable();
            $table->string('proof', 80)->nullable();
            $table->foreignId('home_id')->constrained('workspaces');
            $table->unique(['home_id', 'proof']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('agency_contracts')->exists() || DB::table('agency_brands')->exists()) {
            throw new RuntimeException('Preserve agency contracts, payouts and branding before rollback.');
        }
        foreach (['agency_payouts', 'agency_cycles', 'agency_contracts', 'agency_brands'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
