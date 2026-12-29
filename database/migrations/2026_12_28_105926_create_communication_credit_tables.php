<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['workspace_communications', 'voice_calls'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->boolean('metered')->default(false);
            });
        }
        Schema::create('credit_wallets', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->constrained();
            $table->string('channel', 12);
            $table->unsignedBigInteger('balance')->default(0);
            $table->primary(['workspace_id', 'channel']);
        });
        Schema::create('credit_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->uuid('reference')->unique();
            $table->string('channel', 12);
            $table->unsignedInteger('units');
            $table->unsignedInteger('amount');
            $table->char('currency', 3);
            $table->string('provider', 12);
            $table->string('provider_id')->nullable();
            $table->string('payment_id')->nullable();
            $table->string('status', 16);
            $table->text('checkout_url')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['provider', 'payment_id']);
            $table->unique(['provider', 'provider_id']);
            $table->index(['workspace_id', 'status', 'expires_at']);
        });
        Schema::create('credit_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('channel', 12);
            $table->unsignedBigInteger('source_id');
            $table->string('status', 12);
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['channel', 'source_id']);
        });
    }

    public function down(): void
    {
        foreach (['workspace_communications', 'voice_calls'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('metered');
            });
        }
        Schema::dropIfExists('credit_usage');
        Schema::dropIfExists('credit_orders');
        Schema::dropIfExists('credit_wallets');
    }
};
