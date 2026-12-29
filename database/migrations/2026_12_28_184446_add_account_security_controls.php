<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('allowed_ips')->nullable();
            $table->unsignedInteger('security_version')->default(0);
            $table->text('authenticator_secret')->nullable();
            $table->unsignedBigInteger('authenticator_counter')->nullable();
            $table->text('recovery_codes')->nullable();
        });
        Schema::create('account_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 64)->unique();
            $table->string('address', 45);
            $table->string('agent', 240);
            $table->timestamp('last_seen')->index();
            $table->timestamp('revoked_at')->nullable();
        });
        Schema::create('account_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 48);
            $table->string('address', 45);
            $table->string('agent', 240);
            $table->boolean('flagged')->default(false);
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_events');
        Schema::dropIfExists('account_sessions');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['allowed_ips', 'security_version', 'authenticator_secret', 'authenticator_counter', 'recovery_codes']);
        });
    }
};
