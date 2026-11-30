<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_face_collections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->string('rekognition_collection_id', 255);
            $table->string('status', 32)->default('indexing'); // indexing|ready|failed
            $table->unsignedInteger('indexed_assets')->default(0);
            $table->unsignedInteger('face_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_faces', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('event_asset_id');
            $table->string('rekognition_face_id', 255);
            $table->unsignedBigInteger('event_person_id')->nullable();
            $table->decimal('confidence', 8, 3)->nullable();
            $table->json('bounding_box')->nullable();
            $table->boolean('clustered')->default(false);
            $table->timestamps();

            $table->unique(['event_id', 'rekognition_face_id'], 'event_faces_rekognition_unique');
            $table->index(['event_id', 'clustered']);
            $table->index('event_asset_id');
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            $table->foreign('event_asset_id')->references('id')->on('event_assets')->cascadeOnDelete();
        });

        Schema::create('event_people', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->string('rekognition_user_id', 255)->nullable();
            $table->string('display_name', 120)->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->unsignedBigInteger('cover_face_id')->nullable();
            $table->unsignedInteger('photo_count')->default(0);
            $table->timestamps();

            $table->unique(['event_id', 'rekognition_user_id'], 'event_people_user_unique');
            $table->index(['event_id', 'is_hidden']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::table('event_faces', function (Blueprint $table) {
            $table->foreign('event_person_id')->references('id')->on('event_people')->nullOnDelete();
        });

        Schema::create('event_person_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_person_id');
            $table->unsignedBigInteger('event_asset_id');
            $table->timestamps();

            $table->unique(['event_person_id', 'event_asset_id'], 'event_person_assets_unique');
            $table->foreign('event_person_id')->references('id')->on('event_people')->cascadeOnDelete();
            $table->foreign('event_asset_id')->references('id')->on('event_assets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_person_assets');
        Schema::table('event_faces', function (Blueprint $table) {
            $table->dropForeign(['event_person_id']);
        });
        Schema::dropIfExists('event_people');
        Schema::dropIfExists('event_faces');
        Schema::dropIfExists('event_face_collections');
    }
};
