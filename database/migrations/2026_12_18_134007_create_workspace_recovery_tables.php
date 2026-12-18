<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_recovery', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('workspace_invoices');
            $table->string('kind', 16);
            $table->string('state', 16)->default('pending');
            $table->text('body');
            $table->string('locale', 10)->nullable();
            $table->date('received_on')->nullable();
            $table->text('summary')->nullable();
            $table->boolean('disputed')->default(false);
            $table->date('promised_on')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->unsignedBigInteger('balance');
            $table->string('source');
            $table->unsignedInteger('tokens')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_recovery');
    }
};
