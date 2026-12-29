<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_billing_events', function (Blueprint $table): void {
            $table->string('failed_invoice', 100)->nullable();
        });
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->timestamp('retention_opted_at')->nullable()->index();
            $table->string('retention_recipient', 64)->nullable();
        });
        Schema::table('workspace_subscriptions', function (Blueprint $table): void {
            $table->string('cancel_reason', 32)->nullable();
            $table->string('bonus_code', 40)->nullable();
            $table->unsignedInteger('bonus_units')->default(0);
            $table->timestamp('bonus_at')->nullable();
        });
        Schema::create('retention_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->string('campaign', 20);
            $table->string('occasion', 64);
            $table->string('status', 16);
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'occasion']);
            $table->index(['workspace_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_notices');
        Schema::table('workspace_billing_events', function (Blueprint $table): void {
            $table->dropColumn('failed_invoice');
        });
        Schema::table('workspace_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['cancel_reason', 'bonus_code', 'bonus_units', 'bonus_at']);
        });
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropIndex(['retention_opted_at']);
            $table->dropColumn(['retention_opted_at', 'retention_recipient']);
        });
    }
};
