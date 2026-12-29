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
        Schema::table('workspace_billing_events', function (Blueprint $table): void {
            $table->string('event_plan', 32)->nullable();
        });
        Schema::table('workspace_subscriptions', function (Blueprint $table) {
            $table->string('cycle', 12)->default('monthly');
            $table->string('next_plan', 32)->nullable();
            $table->string('next_price')->nullable();
            $table->string('change_state', 20)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workspace_billing_events', function (Blueprint $table): void {
            $table->dropColumn('event_plan');
        });
        Schema::table('workspace_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['cycle', 'next_plan', 'next_price', 'change_state']);
        });
    }
};
