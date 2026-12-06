<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 32)->index();
            $table->string('mock_key', 32)->nullable();
            $table->string('name', 120);
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('default_guests')->default(100);
            $table->string('icon', 32)->nullable();
            $table->text('guest_note')->nullable();
            $table->json('totals')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['event_type', 'version']);
        });

        Schema::create('budget_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('budget_templates')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('title', 255);
            $table->string('basis', 8)->default('fixed'); // head|fixed|pct
            $table->unsignedInteger('low')->default(0);
            $table->unsignedInteger('mid')->default(0);
            $table->unsignedInteger('high')->default(0);
            $table->json('sources')->nullable();
            $table->string('category', 120);
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'key']);
        });

        Schema::create('event_budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->unsignedInteger('total')->default(0);
            $table->string('currency', 3)->default('ILS');
            $table->string('template_key', 32)->nullable();
            $table->unsignedTinyInteger('reserve_pct')->nullable();
            $table->unsignedInteger('guaranteed')->nullable();
            $table->unsignedInteger('min_billed')->nullable();
            $table->json('forecast')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_budget_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id')->index();
            $table->string('name', 120);
            $table->string('color', 16)->default('#12100e');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('budget_id')->references('id')->on('event_budgets')->cascadeOnDelete();
        });

        Schema::create('event_budget_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id')->index();
            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->string('title', 255);
            $table->string('vendor_name', 160)->nullable();
            $table->string('vendor_ref', 64)->nullable();
            $table->string('mode', 16)->default('fixed'); // fixed|per_head
            $table->unsignedInteger('unit_price')->nullable();
            $table->unsignedInteger('qty')->nullable();
            $table->unsignedInteger('planned')->nullable();
            $table->unsignedInteger('quote')->nullable();
            $table->unsignedInteger('agreed')->nullable();
            $table->string('status', 16)->default('idea'); // idea|quoted|booked|paid
            $table->text('note')->nullable();
            $table->boolean('reserve')->default(false);
            $table->boolean('scale')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('budget_id')->references('id')->on('event_budgets')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('event_budget_categories')->nullOnDelete();
        });

        Schema::create('event_budget_quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('expense_id')->index();
            $table->string('vendor_name', 160);
            $table->unsignedInteger('amount');
            $table->text('includes')->nullable();
            $table->boolean('picked')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('expense_id')->references('id')->on('event_budget_expenses')->cascadeOnDelete();
        });

        Schema::create('event_budget_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('expense_id')->index();
            $table->string('label', 160);
            $table->unsignedInteger('amount');
            $table->date('due_date')->nullable();
            $table->date('paid_at')->nullable();
            $table->string('method', 32)->nullable();
            $table->unsignedBigInteger('task_id')->nullable()->index();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('expense_id')->references('id')->on('event_budget_expenses')->cascadeOnDelete();
            $table->foreign('task_id')->references('id')->on('event_tasks')->nullOnDelete();
        });

        Schema::create('event_budget_gifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id')->index();
            $table->unsignedBigInteger('event_guest_id')->index();
            $table->string('kind', 32)->default('transfer'); // check|bit|paybox|cash|transfer|bank|card
            $table->string('status', 32)->default('expected'); // received|check_pending|expected|none
            $table->unsignedInteger('amount')->default(0);
            $table->date('date')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->foreign('budget_id')->references('id')->on('event_budgets')->cascadeOnDelete();
            $table->foreign('event_guest_id')->references('id')->on('event_guests')->cascadeOnDelete();
        });

        Schema::create('event_budget_group_avgs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id')->index();
            $table->unsignedBigInteger('event_guest_group_id')->index();
            $table->unsignedInteger('avg_per_couple')->default(0);
            $table->timestamps();

            $table->unique(['budget_id', 'event_guest_group_id'], 'budget_group_avg_unique');
            $table->foreign('budget_id')->references('id')->on('event_budgets')->cascadeOnDelete();
            $table->foreign('event_guest_group_id')->references('id')->on('event_guest_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_budget_group_avgs');
        Schema::dropIfExists('event_budget_gifts');
        Schema::dropIfExists('event_budget_payments');
        Schema::dropIfExists('event_budget_quotes');
        Schema::dropIfExists('event_budget_expenses');
        Schema::dropIfExists('event_budget_categories');
        Schema::dropIfExists('event_budgets');
        Schema::dropIfExists('budget_template_items');
        Schema::dropIfExists('budget_templates');
    }
};
