<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('workspace_customers')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->unsignedSmallInteger('terms');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedSmallInteger('early_days')->default(0);
            $table->unsignedBigInteger('fee')->default(0);
            $table->unsignedSmallInteger('grace')->default(0);
            $table->date('start_on');
            $table->date('next_on')->nullable()->index();
            $table->string('issue')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedBigInteger('early_discount')->default(0);
            $table->date('discount_until')->nullable();
            $table->unsignedBigInteger('late_fee')->default(0);
            $table->date('fee_on')->nullable()->index();
            $table->unsignedBigInteger('fee_for')->nullable()->unique();
            $table->unique(['template_id', 'issued_on']);
        });
        Schema::create('customer_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('workspace_customers')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->unsignedBigInteger('credit_limit')->nullable();
            $table->boolean('statements')->default(false);
            $table->unique(['customer_id', 'currency']);
        });
        Schema::create('monthly_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('policy_id')->constrained('customer_policies')->cascadeOnDelete();
            $table->date('period');
            $table->longText('snapshot');
            $table->timestamp('created_at');
            $table->unique(['policy_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_statements');
        Schema::dropIfExists('customer_policies');
        Schema::table('workspace_invoices', function (Blueprint $table): void {
            $table->dropUnique(['template_id', 'issued_on']);
            $table->dropUnique(['fee_for']);
            $table->dropIndex(['fee_on']);
            $table->dropColumn(['template_id', 'early_discount', 'discount_until', 'late_fee', 'fee_on', 'fee_for']);
        });
        Schema::dropIfExists('invoice_templates');
    }
};
