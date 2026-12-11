<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event AI assistant ("עוזר האירוע החכם"): chat threads per event + host, their messages (text + UI blocks),
 * action cards waiting for the host's confirmation, and the cached deterministic insights per event.
 * Prompts sent to the model are never stored here (ai_usage_logs keeps counts/cost only).
 * Retention: threads untouched for config('assistant.retention_days') days are pruned (assistant:prune).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_assistant_threads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('user_id');
            $table->string('title', 80)->nullable();
            $table->string('title_source', 8)->default('auto'); // auto|user
            $table->string('page_origin', 24)->nullable();
            $table->text('summary')->nullable(); // rolling summary of turns that left the window
            $table->unsignedBigInteger('summary_upto_message_id')->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['event_id', 'user_id', 'last_message_at']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('event_assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('thread_id');
            $table->string('role', 12); // user|assistant
            $table->text('content');
            $table->json('blocks')->nullable(); // UI blocks: insight / action / vendors / chips / sources
            $table->string('page', 24)->nullable();
            $table->unsignedBigInteger('ai_usage_log_id')->nullable(); // null = deterministic answer (free)
            $table->string('client_msg_id', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['thread_id', 'id']);
            $table->unique(['thread_id', 'client_msg_id']);
            $table->foreign('thread_id')->references('id')->on('event_assistant_threads')->cascadeOnDelete();
        });

        Schema::create('event_assistant_actions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('user_id');
            $table->string('kind', 40); // tool name, e.g. add_guest
            $table->json('arguments');
            $table->string('state', 12)->default('pending'); // pending|done|rejected|failed
            $table->json('result')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'state']);
            $table->foreign('message_id')->references('id')->on('event_assistant_messages')->cascadeOnDelete();
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_assistant_insights_cache', function (Blueprint $table) {
            $table->unsignedBigInteger('event_id')->primary();
            $table->json('payload');
            $table->string('data_hash', 64);
            $table->json('dismissed')->nullable(); // {"insight_key": "data_hash at dismiss time"}
            $table->timestamp('computed_at')->nullable();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_assistant_insights_cache');
        Schema::dropIfExists('event_assistant_actions');
        Schema::dropIfExists('event_assistant_messages');
        Schema::dropIfExists('event_assistant_threads');
    }
};
