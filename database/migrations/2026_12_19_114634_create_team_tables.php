<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('email');
            $table->string('role', 16);
            $table->char('invite_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['workspace_id', 'email']);
            $table->unique(['workspace_id', 'user_id']);
        });
        Schema::create('team_cases', function (Blueprint $table): void {
            $table->foreignId('invoice_id')->primary()->constrained('workspace_invoices');
            $table->foreignId('agent_id')->nullable()->constrained('users');
            $table->string('stage', 16)->default('open');
            $table->timestamp('review_by')->nullable();
        });
        Schema::create('team_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('invoice_id')->nullable()->constrained('workspace_invoices');
            $table->string('action', 350);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_events');
        Schema::dropIfExists('team_cases');
        Schema::dropIfExists('team_members');
    }
};
