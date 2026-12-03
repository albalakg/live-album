<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin app (t223u): one row per admin mutation — who did it, what, on which record, and the values before/after.
 * Secrets (passwords, reset tokens) are never stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->index();
            $table->string('action', 64)->index();          // user.update | user.disable | event.archive | ...
            $table->string('target_type', 32);              // user | event
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('client_environment', 16)->nullable(); // what the admin UI said it was pointed at (local | prod)
            $table->string('server_environment', 32)->nullable(); // app()->environment() on the server that wrote the row
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
