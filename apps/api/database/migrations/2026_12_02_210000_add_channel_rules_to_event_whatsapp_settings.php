<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest messages v2 (Gal, 2 Dec 2026): default channel + per-guest overrides, holidays rule, AI auto-update,
 * guided setup, caterer report and the daily digest toggle. Additive and nullable only: null keeps today's behaviour
 * (WhatsApp first, holidays / auto-update / digest on, setup inferred from existing activity).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_whatsapp_settings', function (Blueprint $table) {
            $table->string('default_channel', 16)->nullable()->after('sms_fallback_enabled'); // whatsapp | sms
            $table->boolean('holidays_guard_enabled')->nullable()->after('default_channel');
            $table->boolean('auto_apply_ai')->nullable()->after('holidays_guard_enabled');
            $table->boolean('daily_digest_enabled')->nullable()->after('auto_apply_ai');
            $table->json('guest_overrides')->nullable()->after('daily_digest_enabled'); // {"<guest_id>": {"channel": "sms", "rules": "always"}}
            $table->string('caterer_phone', 32)->nullable()->after('guest_overrides');
            $table->timestamp('setup_completed_at')->nullable()->after('caterer_phone');
        });
    }

    public function down(): void
    {
        Schema::table('event_whatsapp_settings', function (Blueprint $table) {
            $table->dropColumn(['default_channel', 'holidays_guard_enabled', 'auto_apply_ai', 'daily_digest_enabled', 'guest_overrides', 'caterer_phone', 'setup_completed_at']);
        });
    }
};
