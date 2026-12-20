<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_entries', function (Blueprint $table): void {
            $table->string('category', 32)->nullable();
            $table->string('classified_by', 16)->nullable();
        });
        Schema::create('bank_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->string('provider', 16);
            $table->string('account', 40);
            $table->char('identity', 64);
            $table->date('starts_on');
            $table->string('state', 16);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'provider']);
        });
    }

    public function down(): void
    {
        if (DB::table('bank_sources')->exists() || DB::table('bank_entries')->whereNotNull('category')->exists()) {
            throw new RuntimeException('Preserve bank sources and categories.');
        }
        Schema::dropIfExists('bank_sources');
        Schema::table('bank_entries', function (Blueprint $table): void {
            $table->dropColumn(['category', 'classified_by']);
        });
    }
};
