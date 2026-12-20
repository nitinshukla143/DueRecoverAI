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
        Schema::create('payment_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('workspace_payments');
            $table->uuid('reference')->unique();
            $table->string('external_id')->nullable()->unique();
            $table->string('kind', 20);
            $table->string('state', 40);
            $table->unsignedBigInteger('amount');
            $table->string('reason')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('owner_id')->nullable();
            $table->boolean('open')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('payment_cases')->exists()) {
            throw new RuntimeException('Preserve financial case history.');
        }
        Schema::dropIfExists('payment_cases');
    }
};
