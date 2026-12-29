<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan', 32);
            $table->string('timeline', 16);
            $table->string('stage', 16)->default('new');
            $table->string('recipient', 64)->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('delivery', 16)->default('off');
            $table->timestamp('due_at')->nullable();
            $table->unsignedInteger('price_usd')->nullable();
            $table->unsignedInteger('price_inr')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamps();
            $table->index(['delivery', 'due_at']);
            $table->index(['stage', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_leads');
    }
};
