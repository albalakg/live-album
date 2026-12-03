<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Core guest record for an event. Shared identity used across features
 * (WhatsApp, table planning, payments, etc.). Feature-specific data lives
 * in dedicated tables keyed by guest_id.
 */
class EventGuest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'event_id',
        'full_name',
        'phone',
        'phone_hash',
        'email',
        'email_hash',
        'status',
        'party_size',
        'kids_count',
        'vegetarian_count',
        'vegan_count',
        'allergies',
        'group_key',
        'group_id',
        'side',
        'notes',
        'metadata',
        'wa_opted_out_at',
        'rsvp_responded_at',
        'rsvp_source',
    ];

    protected $casts = [
        'full_name' => 'encrypted',
        'phone'     => 'encrypted',
        'email'     => 'encrypted',
        'notes'     => 'encrypted',
        'allergies' => 'encrypted',
        'metadata'  => 'array',
        'wa_opted_out_at'   => 'datetime',
        'rsvp_responded_at' => 'datetime',
    ];

    /**
     * Keep the menu counts consistent with party_size: kids <= people, vegetarian + vegan <= people.
     * Kids and diet are independent categories (a vegan child counts in both).
     */
    public function clampMealCounts(): static
    {
        $party = max(1, (int) $this->party_size);
        $this->kids_count = max(0, min($party, (int) $this->kids_count));
        $this->vegetarian_count = max(0, min($party, (int) $this->vegetarian_count));
        $this->vegan_count = max(0, min($party - $this->vegetarian_count, (int) $this->vegan_count));

        return $this;
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function group()
    {
        return $this->belongsTo(EventGuestGroup::class, 'group_id');
    }

    public function whatsappCampaignGuests()
    {
        return $this->hasMany(WhatsAppCampaignGuest::class, 'guest_id');
    }

    public function whatsappCampaigns()
    {
        return $this->belongsToMany(WhatsAppCampaign::class, 'whatsapp_campaign_guests', 'guest_id', 'campaign_id')
            ->withPivot(['status', 'sent_at', 'error_message']);
    }
}
