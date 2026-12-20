<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_feeds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->foreignId('owner_id')->constrained('users');
            $table->string('mode', 16);
            $table->string('account', 40);
            $table->char('identity', 64);
            $table->text('credentials')->nullable();
            $table->char('currency', 3);
            $table->date('starts_on');
            $table->bigInteger('opening');
            $table->bigInteger('current')->nullable();
            $table->bigInteger('expected')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->string('task', 100)->nullable()->unique();
            $table->string('state', 24)->index();
            $table->timestamps();
            $table->unique(['workspace_id', 'identity']);
            $table->unique(['workspace_id', 'account']);
        });
    }

    public function down(): void
    {
        if (DB::table('bank_feeds')->exists()) {
            throw new RuntimeException('Preserve bank connection history.');
        }
        Schema::dropIfExists('bank_feeds');
    }
};
