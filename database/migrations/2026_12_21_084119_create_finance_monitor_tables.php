<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_monitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->foreignId('owner_id')->constrained('users');
            $table->char('currency', 3);
            $table->boolean('enabled');
            $table->unsignedTinyInteger('hour');
            $table->uuid('revision');
            $table->char('email', 64)->nullable();
            $table->char('whatsapp', 64)->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'currency', 'owner_id']);
        });
        Schema::create('finance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monitor_id')->constrained('finance_monitors');
            $table->date('local_day');
            $table->uuid('revision');
            $table->text('snapshot');
            $table->string('decision', 12)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('task_id')->nullable()->constrained('executive_actions');
            $table->string('email', 16);
            $table->string('whatsapp', 16);
            $table->timestamps();
            $table->unique(['monitor_id', 'local_day']);
        });
    }

    public function down(): void
    {
        if (DB::table('finance_monitors')->exists()) {
            throw new RuntimeException('Preserve finance monitor history.');
        }
        Schema::dropIfExists('finance_reviews');
        Schema::dropIfExists('finance_monitors');
    }
};
