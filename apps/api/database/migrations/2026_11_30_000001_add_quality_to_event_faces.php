<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_faces', function (Blueprint $table) {
            if (!Schema::hasColumn('event_faces', 'quality_score')) {
                $table->unsignedTinyInteger('quality_score')->nullable()->after('bounding_box');
            }
            if (!Schema::hasColumn('event_faces', 'quality')) {
                $table->json('quality')->nullable()->after('quality_score');
            }
        });

        Schema::table('event_people', function (Blueprint $table) {
            if (!Schema::hasColumn('event_people', 'best_quality_score')) {
                $table->unsignedTinyInteger('best_quality_score')->nullable()->after('cover_face_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('event_people', function (Blueprint $table) {
            if (Schema::hasColumn('event_people', 'best_quality_score')) {
                $table->dropColumn('best_quality_score');
            }
        });

        Schema::table('event_faces', function (Blueprint $table) {
            foreach (['quality', 'quality_score'] as $col) {
                if (Schema::hasColumn('event_faces', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
