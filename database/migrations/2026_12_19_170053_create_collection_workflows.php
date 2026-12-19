<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('name', 70);
            $table->string('signal', 20);
            $table->unsignedSmallInteger('days');
            $table->string('currency', 3);
            $table->unsignedBigInteger('minimum');
            $table->string('effect', 16);
            $table->boolean('active')->default(false)->index();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
        Schema::table('team_events', function (Blueprint $table): void {
            $table->foreignId('workflow_id')->nullable()->constrained('collection_workflows');
            $table->string('effect', 16)->nullable();
            $table->unique(['workflow_id', 'invoice_id', 'effect'], 'workflow_once');
        });
    }

    public function down(): void
    {
        Schema::table('team_events', function (Blueprint $table): void {
            $table->dropForeign(['workflow_id']);
            $table->dropUnique('workflow_once');
            $table->dropColumn(['workflow_id', 'effect']);
        });
        Schema::dropIfExists('collection_workflows');
    }
};
