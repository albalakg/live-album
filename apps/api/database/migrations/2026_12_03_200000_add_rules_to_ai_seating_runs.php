<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart arrange v2: the AI turns requests into rules and code seats the guests.
 * explanation = the rules with met/partial/unmet, what could not be understood, the AI summary and code stats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_seating_runs', function (Blueprint $table) {
            if (!Schema::hasColumn('ai_seating_runs', 'explanation')) {
                $table->json('explanation')->nullable()->after('warnings');
            }
            if (!Schema::hasColumn('ai_seating_runs', 'latency_ms')) {
                $table->unsignedInteger('latency_ms')->nullable()->after('cost_usd');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_seating_runs', function (Blueprint $table) {
            $table->dropColumn(['explanation', 'latency_ms']);
        });
    }
};
