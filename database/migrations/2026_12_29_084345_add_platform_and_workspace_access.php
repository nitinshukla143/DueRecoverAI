<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('platform_admin')->default(false);
            $table->timestamp('suspended_at')->nullable();
        });
        Schema::create('workspace_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('name', 40);
            $table->json('permissions');
            $table->unique(['workspace_id', 'name']);
        });
    }

    public function down(): void
    {
        if (DB::table('workspace_roles')->exists() || DB::table('users')->where('platform_admin', true)->orWhereNotNull('suspended_at')->exists() || DB::table('team_members')->whereNotIn('role', ['agent', 'manager'])->exists()) {
            throw new RuntimeException('Resolve active access controls before removing this migration.');
        }
        Schema::dropIfExists('workspace_roles');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['platform_admin', 'suspended_at']);
        });
    }
};
