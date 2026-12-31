<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional printable QR card style overrides.
 * NULL means today's look (template colours, centred stack, default sizes).
 * Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'qr_card_style')) {
                $column = $table->json('qr_card_style')->nullable();
                if (Schema::hasColumn('event_configs', 'qr_card_text')) {
                    $column->after('qr_card_text');
                }
            }
        });
    }

    public function down(): void
    {
        // Add-only policy: do not drop columns on rollback.
    }
};
