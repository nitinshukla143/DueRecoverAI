<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->string('name', 80);
            $table->smallInteger('growth');
            $table->unsignedTinyInteger('delay');
            $table->string('category', 32);
            $table->unsignedTinyInteger('cut');
            $table->bigInteger('adjustment');
            $table->unsignedTinyInteger('week');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency', 'name']);
        });
        Schema::create('plan_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->foreignId('owner_id')->constrained('users');
            $table->char('currency', 3);
            $table->unsignedTinyInteger('hour');
            $table->char('email', 64)->nullable();
            $table->char('whatsapp', 64)->nullable();
            $table->uuid('revision');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency']);
        });
        Schema::create('plan_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained('plan_subscriptions');
            $table->uuid('revision');
            $table->string('channel', 12);
            $table->date('local_day');
            $table->string('state', 16);
            $table->timestamps();
            $table->unique(['subscription_id', 'channel', 'local_day']);
        });
    }

    public function down(): void
    {
        foreach (['plan_notifications', 'plan_subscriptions', 'financial_scenarios'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Preserve scenarios and alert history.');
            }
        }
        Schema::dropIfExists('plan_notifications');
        Schema::dropIfExists('plan_subscriptions');
        Schema::dropIfExists('financial_scenarios');
    }
};
