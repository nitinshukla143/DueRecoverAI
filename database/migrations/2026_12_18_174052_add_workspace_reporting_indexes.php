<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_invoices', function (Blueprint $table) {
            $table->index(['workspace_id', 'created_at']);
            $table->index(['workspace_id', 'currency']);
        });
        Schema::table('workspace_subscriptions', fn (Blueprint $table) => $table->index(['status', 'paid_until']));
    }

    public function down(): void
    {
        Schema::table('workspace_invoices', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'created_at']);
            $table->dropIndex(['workspace_id', 'currency']);
        });
        Schema::table('workspace_subscriptions', fn (Blueprint $table) => $table->dropIndex(['status', 'paid_until']));
    }
};
