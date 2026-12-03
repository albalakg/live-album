<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 32)->index();
            $table->string('name', 120);
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['event_type', 'version']);
        });

        Schema::create('task_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('task_templates')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('title', 255);
            $table->string('category', 32);
            $table->unsignedSmallInteger('offset_value')->default(0);
            $table->string('offset_unit', 8)->default('day'); // day|week|month
            $table->string('offset_dir', 8)->default('before'); // before|on|after
            $table->string('priority', 8)->default('medium'); // high|medium|low
            $table->unsignedTinyInteger('default_owner_slot')->nullable();
            $table->string('vendor_category', 32)->nullable();
            $table->unsignedInteger('est_cost')->nullable();
            $table->json('checklist')->nullable();
            $table->json('depends_on_keys')->nullable();
            $table->json('applies_if')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'key']);
        });

        Schema::create('event_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('template_item_id')->nullable()->index();
            $table->string('title', 255);
            $table->string('category', 32)->default('plan');
            $table->string('status', 16)->default('todo'); // todo|in_progress|done
            $table->string('priority', 8)->default('medium');
            $table->unsignedBigInteger('owner_user_id')->nullable()->index();
            $table->string('owner_label', 120)->nullable();
            $table->unsignedSmallInteger('offset_value')->default(0);
            $table->string('offset_unit', 8)->default('day');
            $table->string('offset_dir', 8)->default('before');
            $table->date('pinned_due_date')->nullable();
            $table->date('due_date')->nullable()->index();
            $table->unsignedInteger('est_cost')->nullable();
            $table->unsignedInteger('actual_cost')->nullable();
            $table->string('vendor_category', 32)->nullable();
            $table->string('vendor_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('reminder_days')->default(3);
            $table->string('source', 16)->default('manual'); // template|ai|manual
            $table->text('ai_reason')->nullable();
            $table->string('template_key', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->date('last_reminded_on')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            $table->foreign('template_item_id')->references('id')->on('task_template_items')->nullOnDelete();
            $table->foreign('owner_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('event_task_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id')->index();
            $table->string('text', 255);
            $table->boolean('is_done')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('task_id')->references('id')->on('event_tasks')->cascadeOnDelete();
        });

        Schema::create('event_task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id')->index();
            $table->unsignedBigInteger('depends_on_task_id')->index();
            $table->timestamps();

            $table->unique(['task_id', 'depends_on_task_id']);
            $table->foreign('task_id')->references('id')->on('event_tasks')->cascadeOnDelete();
            $table->foreign('depends_on_task_id')->references('id')->on('event_tasks')->cascadeOnDelete();
        });

        Schema::create('event_task_template_removals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('template_item_id')->index();
            $table->timestamps();

            $table->unique(['event_id', 'template_item_id']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            $table->foreign('template_item_id')->references('id')->on('task_template_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_task_template_removals');
        Schema::dropIfExists('event_task_dependencies');
        Schema::dropIfExists('event_task_checklist_items');
        Schema::dropIfExists('event_tasks');
        Schema::dropIfExists('task_template_items');
        Schema::dropIfExists('task_templates');
    }
};
