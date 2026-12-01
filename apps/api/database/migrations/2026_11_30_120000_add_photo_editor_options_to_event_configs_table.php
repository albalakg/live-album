<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest photo editor settings per event, e.g. {"disabled_tools":["draw","stickers"]}.
 * NULL means every tool is on. Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'photo_editor_options')) {
                $column = $table->json('photo_editor_options')->nullable();
                if (Schema::hasColumn('event_configs', 'live_screen_options')) {
                    $column->after('live_screen_options');
                }
            }
        });
    }

    public function down(): void
    {
        // Add-only policy: do not drop columns on rollback.
    }
};
