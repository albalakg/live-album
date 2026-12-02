<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventWhatsAppSetting extends Model
{
    protected $table = 'event_whatsapp_settings';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $fillable = [
        'event_id', 'quiet_hours_enabled', 'shabbat_guard_enabled', 'sms_fallback_enabled',
        'pro_addon', 'topups', 'test_sends_used', 'variables', 'rsvp_config',
        'default_channel', 'holidays_guard_enabled', 'auto_apply_ai', 'daily_digest_enabled', 'guest_overrides', 'caterer_phone', 'setup_completed_at',
    ];

    public const CHANNELS = ['whatsapp', 'sms'];

    /** Per-guest sending rules: always = ignore quiet hours / Shabbat / holidays, strict = never in those windows. */
    public const GUEST_RULES = ['always', 'strict'];

    protected $casts = [
        'quiet_hours_enabled'   => 'boolean',
        'shabbat_guard_enabled' => 'boolean',
        'sms_fallback_enabled'  => 'boolean',
        'pro_addon'             => 'boolean',
        'topups'                => 'integer',
        'test_sends_used'       => 'integer',
        'variables'             => 'array',
        'rsvp_config'           => 'array',
        'holidays_guard_enabled' => 'boolean',
        'auto_apply_ai'         => 'boolean',
        'daily_digest_enabled'  => 'boolean',
        'guest_overrides'       => 'array',
        'setup_completed_at'    => 'datetime',
    ];

    public function channel(): string
    {
        return in_array($this->default_channel, self::CHANNELS, true) ? $this->default_channel : 'whatsapp';
    }

    /** @return array{channel: ?string, rules: ?string} */
    public function overrideFor(int $guest_id): array
    {
        $o = (array) (($this->guest_overrides ?? [])[(string) $guest_id] ?? []);

        return [
            'channel' => in_array($o['channel'] ?? null, self::CHANNELS, true) ? $o['channel'] : null,
            'rules' => in_array($o['rules'] ?? null, self::GUEST_RULES, true) ? $o['rules'] : null,
        ];
    }

    public function channelFor(int $guest_id): string
    {
        return $this->overrideFor($guest_id)['channel'] ?? $this->channel();
    }

    public function holidaysOn(): bool
    {
        return $this->holidays_guard_enabled !== false;
    }

    public function autoApplyOn(): bool
    {
        return $this->auto_apply_ai !== false;
    }
}
