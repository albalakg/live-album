<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest menu fields (Gal, 3 Dec 2026): kids and vegetarian / vegan head counts per invitation, plus allergies.
 * party_size stays the total number of people (kids included). Additive only: counts default to 0 and
 * allergies is nullable, so the code that is already deployed keeps working before and after this runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_guests', function (Blueprint $table) {
            if (!Schema::hasColumn('event_guests', 'kids_count')) {
                $table->unsignedTinyInteger('kids_count')->default(0)->after('party_size');
            }
            if (!Schema::hasColumn('event_guests', 'vegetarian_count')) {
                $table->unsignedTinyInteger('vegetarian_count')->default(0)->after('kids_count');
            }
            if (!Schema::hasColumn('event_guests', 'vegan_count')) {
                $table->unsignedTinyInteger('vegan_count')->default(0)->after('vegetarian_count');
            }
            if (!Schema::hasColumn('event_guests', 'allergies')) {
                $table->text('allergies')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('event_guests', function (Blueprint $table) {
            $table->dropColumn(['kids_count', 'vegetarian_count', 'vegan_count', 'allergies']);
        });
    }
};
