<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_inbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('invoice_id')->nullable()->constrained('workspace_invoices');
            $table->foreignId('recovery_id')->nullable()->unique()->constrained('workspace_recovery');
            $table->char('event_key', 64)->unique();
            $table->string('channel', 16);
            $table->string('sender');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->string('category', 32);
            $table->string('source', 32);
            $table->string('match_reason', 48);
            $table->timestamp('received_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'received_at']);
        });
        Schema::create('workspace_contact_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->string('channel', 16);
            $table->string('recipient');
            $table->string('reason', 60);
            $table->timestamps();
            $table->unique(['workspace_id', 'channel', 'recipient'], 'contact_block_unique');
        });
        Schema::table('workspace_communications', function (Blueprint $table) {
            $table->string('delivery_status', 24)->nullable();
            $table->timestamp('delivery_at')->nullable();
            $table->index(['channel', 'provider_id'], 'outbound_provider_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_communications', function (Blueprint $table) {
            $table->dropIndex('outbound_provider_lookup');
            $table->dropColumn(['delivery_status', 'delivery_at']);
        });
        Schema::dropIfExists('workspace_contact_blocks');
        Schema::dropIfExists('workspace_inbox');
    }
};
