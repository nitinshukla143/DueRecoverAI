<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->string('industry', 24)->nullable();
            $table->boolean('guide_hidden')->default(false);
            $table->timestamp('tour_completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['industry', 'guide_hidden', 'tour_completed_at']);
        });
    }
};
