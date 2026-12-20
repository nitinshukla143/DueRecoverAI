<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces');
            $table->string('account', 40);
            $table->string('transaction_id', 100);
            $table->string('reference', 120);
            $table->char('currency', 3);
            $table->bigInteger('amount');
            $table->unsignedBigInteger('fee');
            $table->date('posted_on');
            $table->string('description');
            $table->string('state', 16)->default('pending');
            $table->timestamp('matched_at')->nullable();
            $table->foreignId('reviewer')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['workspace_id', 'account', 'transaction_id']);
            $table->index(['workspace_id', 'state', 'posted_on']);
        });
        Schema::create('bank_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('bank_entries');
            $table->string('source', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('reference');
            $table->bigInteger('amount');
            $table->unique(['source', 'source_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('bank_entries')->exists()) {
            throw new RuntimeException('Preserve statement history before rollback.');
        }
        Schema::dropIfExists('bank_links');
        Schema::dropIfExists('bank_entries');
    }
};
