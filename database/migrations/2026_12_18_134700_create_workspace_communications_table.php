<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_id')->constrained('workspace_recovery');
            $table->foreignId('authorized_by')->constrained('users');
            $table->string('channel', 16);
            $table->boolean('live');
            $table->string('recipient');
            $table->text('body');
            $table->string('template')->nullable();
            $table->string('timezone', 64);
            $table->dateTime('scheduled_at');
            $table->unsignedTinyInteger('step');
            $table->string('status', 20)->default('scheduled');
            $table->string('reason')->nullable();
            $table->string('provider_id')->nullable();
            $table->timestamps();
            $table->unique(['recovery_id', 'channel', 'step']);
            $table->index(['status', 'scheduled_at']);
        });
        Schema::table('workspace_customers', function (Blueprint $table) {
            $table->boolean('whatsapp_opt_in')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_communications');
        Schema::table('workspace_customers', function (Blueprint $table) {
            $table->dropColumn('whatsapp_opt_in');
        });
    }
};
