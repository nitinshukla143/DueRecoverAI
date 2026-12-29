<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const Indexes = [
        'workspace_payments' => ['invoice_id', 'paid_on'],
        'workspace_billing_events' => ['subscription_id', 'occurred_at', 'id'],
        'jobs' => ['queue', 'reserved_at', 'available_at'],
    ];

    public function up(): void
    {
        foreach (self::Indexes as $table => $columns) {
            Schema::table($table, fn (Blueprint $schema) => $schema->index($columns, 'ops_'.$table));
        }
        Schema::create('analytics_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained();
            $table->foreignId('owner_id')->constrained('users');
            $table->uuid('reference')->unique();
            $table->string('format', 4);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('months');
            $table->unsignedSmallInteger('days');
            $table->string('status', 16)->default('queued');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['workspace_id', 'owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_exports');
        foreach (self::Indexes as $table => $columns) {
            Schema::table($table, fn (Blueprint $schema) => $schema->dropIndex('ops_'.$table));
        }
    }
};
