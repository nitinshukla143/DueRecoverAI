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
        Schema::table('workspace_customers', function (Blueprint $table): void {
            $table->boolean('voice_opt_in')->default(false);
        });
        Schema::create('voice_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->foreignId('invoice_id')->constrained('workspace_invoices');
            $table->foreignId('customer_id')->constrained('workspace_customers');
            $table->string('phone', 16);
            $table->string('language', 10);
            $table->string('timezone');
            $table->unsignedBigInteger('balance');
            $table->boolean('live');
            $table->dateTime('scheduled_at');
            $table->string('state', 24)->default('scheduled');
            $table->index(['state', 'scheduled_at']);
            $table->string('sid')->nullable()->unique();
            $table->timestamp('accepted_at')->nullable();
            $table->text('transcript')->nullable();
            $table->foreignId('recovery_id')->nullable()->constrained('workspace_recovery');
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('voice_calls')->exists() || DB::table('consent_events')->where('channel', 'voice')->exists()) {
            throw new RuntimeException('Preserve voice records before rollback.');
        }
        Schema::dropIfExists('voice_calls');
        Schema::table('workspace_customers', function (Blueprint $table): void {
            $table->dropColumn('voice_opt_in');
        });
    }
};
