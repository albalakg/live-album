<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v3 event setup choices, stored per event:
 * - chosen_tools: JSON list of tool keys shown in the event menu, e.g. ["guests","tasks"].
 *   NULL means the host never chose (legacy events show every tool).
 * - guest_estimate / planning_stage: short option keys picked in the setup wizard.
 * Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'chosen_tools')) {
                $table->json('chosen_tools')->nullable();
            }
            if (!Schema::hasColumn('event_configs', 'guest_estimate')) {
                $table->string('guest_estimate', 64)->nullable();
            }
            if (!Schema::hasColumn('event_configs', 'planning_stage')) {
                $table->string('planning_stage', 64)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Add-only policy: do not drop columns on rollback.
    }
};
