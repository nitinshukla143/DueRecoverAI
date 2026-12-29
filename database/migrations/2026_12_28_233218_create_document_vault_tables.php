<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('series');
            $table->unsignedInteger('revision');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('workspace_customers');
            $table->foreignId('invoice_id')->nullable()->constrained('workspace_invoices');
            $table->string('title', 120);
            $table->string('kind', 16);
            $table->string('mime', 50);
            $table->longText('payload');
            $table->char('digest', 64);
            $table->date('renew_on')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('recipient_hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('signature')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->unique(['series', 'revision']);
            $table->index(['workspace_id', 'superseded_at', 'renew_on']);
            $table->index(['recipient_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
    }
};
