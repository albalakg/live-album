<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_vendors', function (Blueprint $table) {
            if (!Schema::hasColumn('event_vendors', 'is_private')) {
                $table->boolean('is_private')->default(false)->after('vendor_id');
            }
            if (!Schema::hasColumn('event_vendors', 'custom_name')) {
                $table->string('custom_name', 160)->nullable()->after('is_private');
            }
            if (!Schema::hasColumn('event_vendors', 'custom_category_key')) {
                $table->string('custom_category_key', 32)->nullable()->after('custom_name');
            }
            if (!Schema::hasColumn('event_vendors', 'custom_phone')) {
                $table->string('custom_phone', 40)->nullable()->after('custom_category_key');
            }
            if (!Schema::hasColumn('event_vendors', 'custom_city')) {
                $table->string('custom_city', 80)->nullable()->after('custom_phone');
            }
        });

        // Allow private event vendors without a catalog vendor_id.
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            try {
                Schema::table('event_vendors', function (Blueprint $table) {
                    $table->dropForeign(['vendor_id']);
                });
            } catch (\Throwable) {
                // Foreign key may already have been adjusted
            }
            DB::statement('ALTER TABLE event_vendors MODIFY vendor_id BIGINT UNSIGNED NULL');
            Schema::table('event_vendors', function (Blueprint $table) {
                $table->foreign('vendor_id')->references('id')->on('vendors')->cascadeOnDelete();
            });
        } else {
            Schema::table('event_vendors', function (Blueprint $table) {
                $table->unsignedBigInteger('vendor_id')->nullable()->change();
            });
        }

        Schema::table('event_tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('event_tasks', 'event_vendor_id')) {
                $table->unsignedBigInteger('event_vendor_id')->nullable()->after('vendor_name')->index();
                $table->foreign('event_vendor_id')->references('id')->on('event_vendors')->nullOnDelete();
            }
            if (!Schema::hasColumn('event_tasks', 'vendor_link_state')) {
                $table->string('vendor_link_state', 16)->nullable()->after('event_vendor_id');
            }
            if (!Schema::hasColumn('event_tasks', 'due_time')) {
                $table->string('due_time', 5)->nullable()->after('due_date');
            }
            if (!Schema::hasColumn('event_tasks', 'kind')) {
                $table->string('kind', 16)->default('task')->after('category');
            }
            if (!Schema::hasColumn('event_tasks', 'duration_minutes')) {
                $table->unsignedSmallInteger('duration_minutes')->nullable()->after('due_time');
            }
            if (!Schema::hasColumn('event_tasks', 'location')) {
                $table->string('location', 255)->nullable()->after('duration_minutes');
            }
            if (!Schema::hasColumn('event_tasks', 'vendor_template_key')) {
                $table->string('vendor_template_key', 64)->nullable()->after('template_key');
            }
        });

        if (!Schema::hasTable('event_vendor_generated_tasks')) {
            Schema::create('event_vendor_generated_tasks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('event_vendor_id');
                $table->string('template_key', 64);
                $table->unsignedBigInteger('task_id')->nullable();
                $table->timestamps();

                $table->unique(['event_vendor_id', 'template_key']);
                $table->foreign('event_vendor_id')->references('id')->on('event_vendors')->cascadeOnDelete();
                $table->foreign('task_id')->references('id')->on('event_tasks')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_vendor_generated_tasks');

        Schema::table('event_tasks', function (Blueprint $table) {
            if (Schema::hasColumn('event_tasks', 'event_vendor_id')) {
                try {
                    $table->dropForeign(['event_vendor_id']);
                } catch (\Throwable) {
                }
                $table->dropColumn('event_vendor_id');
            }
            foreach (['vendor_link_state', 'due_time', 'kind', 'duration_minutes', 'location', 'vendor_template_key'] as $col) {
                if (Schema::hasColumn('event_tasks', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('event_vendors', function (Blueprint $table) {
            foreach (['is_private', 'custom_name', 'custom_category_key', 'custom_phone', 'custom_city'] as $col) {
                if (Schema::hasColumn('event_vendors', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
