<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * support_tickets.text was varchar(255), but contact validation allows 1500 characters
 * (the web form allows 1000). Longer messages failed with "Data too long" (HTTP 400).
 * Widening to TEXT keeps every existing row unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('support_tickets')) {
            return;
        }

        DB::statement('ALTER TABLE support_tickets MODIFY `text` TEXT NOT NULL');
    }

    public function down(): void
    {
        // Intentionally left as TEXT: shrinking back to varchar(255) would truncate longer messages.
    }
};
