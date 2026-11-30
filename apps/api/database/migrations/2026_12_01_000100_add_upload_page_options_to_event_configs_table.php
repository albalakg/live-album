<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest upload page cover text layout per event, e.g.
 * {"name":{"position":"top","color":"#ffffff"},"date":{"position":"bottom","color":"#f3d9a4"}}.
 * NULL means defaults (both at the bottom, white). Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'upload_page_options')) {
                $column = $table->json('upload_page_options')->nullable();
                if (Schema::hasColumn('event_configs', 'photo_editor_options')) {
                    $column->after('photo_editor_options');
                }
            }
        });
    }

    public function down(): void
    {
        // Add-only policy: do not drop columns on rollback.
    }
};
