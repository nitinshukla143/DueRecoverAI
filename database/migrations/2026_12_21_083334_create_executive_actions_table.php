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
        Schema::create('executive_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->char('currency', 3);
            $table->string('title', 255);
            $table->date('due_on');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'currency', 'completed_at', 'due_on'], 'executive_due');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('executive_actions')->exists()) {
            throw new RuntimeException('Preserve executive actions before rollback.');
        }
        Schema::dropIfExists('executive_actions');
    }
};
