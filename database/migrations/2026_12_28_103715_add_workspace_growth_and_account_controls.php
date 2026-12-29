<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('login_code')->default(false);
            $table->string('requested_plan', 32)->nullable();
            $table->string('referral', 40)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });
        Schema::table('workspace_ai_usage', function (Blueprint $table): void {
            $table->string('outcome', 24)->default('attempt');
        });
        Schema::create('workspace_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('plan', 32)->nullable();
            $table->string('message', 500)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'kind', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_requests');
        Schema::table('workspace_ai_usage', function (Blueprint $table): void {
            $table->dropColumn('outcome');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['login_code', 'requested_plan', 'referral', 'trial_ends_at']);
        });
    }
};
