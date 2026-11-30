<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'couple_names')) {
                $table->string('couple_names', 255)->nullable()->after('welcome_text');
            }
            if (!Schema::hasColumn('event_configs', 'venue_name')) {
                $table->string('venue_name', 255)->nullable()->after('couple_names');
            }
            if (!Schema::hasColumn('event_configs', 'venue_address')) {
                $table->string('venue_address', 255)->nullable()->after('venue_name');
            }
            if (!Schema::hasColumn('event_configs', 'waze_link')) {
                $table->string('waze_link', 500)->nullable()->after('venue_address');
            }
            if (!Schema::hasColumn('event_configs', 'gift_link')) {
                $table->string('gift_link', 500)->nullable()->after('waze_link');
            }
        });
    }

    public function down(): void
    {
        // Add-only policy: do not drop columns on rollback.
    }
};
