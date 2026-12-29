<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('code', 32)->unique();
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('rate_bps')->default(0);
            $table->unsignedBigInteger('visits')->default(0);
            $table->timestamps();
        });
        Schema::create('affiliate_referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('affiliate_id')->constrained();
            $table->foreignId('user_id')->unique()->constrained();
            $table->unsignedSmallInteger('rate_bps');
            $table->foreignId('event_id')->nullable()->unique()->constrained('workspace_billing_events');
            $table->char('currency', 3)->nullable();
            $table->unsignedBigInteger('gross')->nullable();
            $table->unsignedBigInteger('commission')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->string('status', 16)->default('registered');
            $table->string('transfer_reference', 80)->nullable()->unique();
            $table->timestamps();
            $table->index(['affiliate_id', 'status', 'currency']);
        });
        Schema::create('affiliate_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('affiliate_id')->constrained();
            $table->foreignId('referral_id')->nullable()->constrained('affiliate_referrals');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('action', 32);
            $table->string('reason', 200)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_actions');
        Schema::dropIfExists('affiliate_referrals');
        Schema::dropIfExists('affiliates');
    }
};
