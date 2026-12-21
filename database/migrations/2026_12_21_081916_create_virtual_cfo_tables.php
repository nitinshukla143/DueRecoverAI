<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->string('label', 100);
            $table->string('metric', 16);
            $table->unsignedBigInteger('target');
            $table->date('starts_on');
            $table->date('deadline');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'currency', 'archived_at']);
        });
        Schema::create('cfo_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->foreignId('owner_id')->constrained('users');
            $table->char('currency', 3);
            $table->string('frequency', 12);
            $table->unsignedTinyInteger('hour');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency']);
        });
        Schema::create('cfo_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->date('local_day');
            $table->string('frequency', 12);
            $table->longText('snapshot');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency', 'local_day', 'frequency']);
        });
    }

    public function down(): void
    {
        foreach (['cfo_reports', 'cfo_schedules', 'financial_goals'] as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Preserve CFO goals and report history.');
            }
        }
        Schema::dropIfExists('cfo_reports');
        Schema::dropIfExists('cfo_schedules');
        Schema::dropIfExists('financial_goals');
    }
};
