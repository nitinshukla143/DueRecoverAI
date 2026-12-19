<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->string('brand_name', 80)->nullable();
            $table->string('brand_color', 7)->default('#4338ca');
            $table->string('brand_email')->nullable();
            $table->string('portal_domain', 253)->nullable();
            $table->string('agency_reference', 80)->nullable();
            $table->unsignedBigInteger('agency_fee')->nullable();
            $table->char('fee_currency', 3)->nullable();
        });
        Schema::create('client_portals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('workspace_customers')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('host', 253);
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->index(['workspace_id', 'customer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('client_portals')->exists() || DB::table('workspaces')->whereNotNull('brand_name')->orWhereNotNull('agency_fee')->orWhereNotNull('agency_reference')->orWhereNotNull('portal_domain')->exists()) {
            throw new RuntimeException('Preserve agency records before rollback.');
        }
        Schema::dropIfExists('client_portals');
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['brand_name', 'brand_color', 'brand_email', 'portal_domain', 'agency_reference', 'agency_fee', 'fee_currency']);
        });
    }
};
