<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->bigInteger('balance');
            $table->unsignedBigInteger('reserve');
            $table->date('as_of');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency']);
        });
        Schema::create('cash_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->date('month');
            $table->string('category', 32);
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->unique(['workspace_id', 'currency', 'month', 'category']);
        });
        Schema::create('cash_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->string('category', 32);
            $table->string('label', 120);
            $table->date('due_on');
            $table->unsignedBigInteger('amount');
            $table->string('state', 16)->default('planned');
            $table->foreignId('entry_id')->nullable()->unique()->constrained('bank_entries');
            $table->timestamps();
            $table->index(['workspace_id', 'currency', 'state', 'due_on']);
        });
    }

    public function down(): void
    {
        foreach (['cash_expenses', 'cash_budgets', 'cash_positions'] as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Preserve financial planning records.');
            }
        }
        Schema::dropIfExists('cash_expenses');
        Schema::dropIfExists('cash_budgets');
        Schema::dropIfExists('cash_positions');
    }
};
