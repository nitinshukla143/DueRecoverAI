<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->uuid('reference')->unique();
            $table->string('provider', 16);
            $table->string('plan', 32);
            $table->string('price_id');
            $table->string('provider_id')->nullable();
            $table->text('checkout_url')->nullable();
            $table->dateTime('expires_at');
            $table->string('status', 20)->default('pending');
            $table->dateTime('paid_until')->nullable();
            $table->boolean('cancel_requested')->default(false);
            $table->timestamps();
            $table->unique(['provider', 'provider_id']);
            $table->index(['workspace_id', 'status']);
        });
        Schema::create('workspace_billing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('workspace_subscriptions');
            $table->string('provider', 16);
            $table->string('event_id');
            $table->string('payment_id')->nullable();
            $table->string('type', 40);
            $table->unsignedBigInteger('amount')->nullable();
            $table->char('currency', 3)->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
            $table->unique(['provider', 'payment_id']);
        });
        Schema::create('workspace_ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->timestamp('created_at');
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_ai_usage');
        Schema::dropIfExists('workspace_billing_events');
        Schema::dropIfExists('workspace_subscriptions');
    }
};
