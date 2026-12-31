<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('event_configs', 'gift_enabled')) {
                $table->boolean('gift_enabled')->default(false)->after('gift_link');
            }
            if (!Schema::hasColumn('event_configs', 'gift_mode')) {
                $table->string('gift_mode', 32)->default('external_link')->after('gift_enabled');
            }
        });

        // Keep existing events that already published a gift_link working.
        // New events stay off until the couple turns gifts on.
        $rows = DB::table('event_configs')->select('id', 'gift_link')->get();
        foreach ($rows as $row) {
            $link = trim((string) ($row->gift_link ?? ''));
            if ($this->isValidGiftLink($link)) {
                DB::table('event_configs')->where('id', $row->id)->update([
                    'gift_enabled' => true,
                    'gift_mode' => 'external_link',
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('event_configs', function (Blueprint $table) {
            if (Schema::hasColumn('event_configs', 'gift_mode')) {
                $table->dropColumn('gift_mode');
            }
            if (Schema::hasColumn('event_configs', 'gift_enabled')) {
                $table->dropColumn('gift_enabled');
            }
        });
    }

    private function isValidGiftLink(string $link): bool
    {
        if ($link === '' || strlen($link) > 500) {
            return false;
        }
        if (!preg_match('#^https://#i', $link)) {
            return false;
        }
        if (filter_var($link, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($link);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && trim((string) ($parts['host'] ?? '')) !== '';
    }
};
