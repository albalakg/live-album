<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per AI feature run (a tool loop is one row with steps > 1). Used for the monthly caps and cost tracking.
 * Never stores prompts or model output (they may contain guest names / phones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->string('feature', 48);
            $table->string('tier', 16)->nullable();
            $table->string('provider', 16);
            $table->string('model', 64);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('reasoning_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->string('cost_source', 12)->default('estimate'); // provider | estimate
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedTinyInteger('steps')->default(1);
            $table->string('status', 16); // ok | invalid_output | error
            $table->string('error_code', 48)->nullable();
            $table->string('response_id', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'feature', 'created_at'], 'ai_usage_user_feature_idx');
            $table->index(['feature', 'created_at'], 'ai_usage_feature_idx');
            $table->index('event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
