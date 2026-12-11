<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_REJECTED = 'rejected';

    public const LISTING_SELF_REGISTERED = 'self_registered';
    public const LISTING_PUBLIC_INDEX = 'public_index';

    public const UNIT_EVENT = 'event';
    public const UNIT_HEAD = 'head';

    protected $fillable = [
        'owner_user_id', 'slug', 'name', 'category_id', 'tagline', 'bio', 'phone', 'whatsapp', 'email', 'website',
        'instagram', 'city', 'region', 'lat', 'lng', 'price_from', 'price_on_request', 'price_unit', 'capacity_min',
        'capacity_max', 'years_active', 'status', 'source', 'listing_source', 'public_source_note', 'is_demo', 'verified_at', 'featured_until', 'rating_avg',
        'rating_count', 'response_hours', 'rejection_reason', 'submitted_at', 'approved_at', 'approved_by',
    ];

    protected $casts = [
        'price_from' => 'integer',
        'price_on_request' => 'boolean',
        'capacity_min' => 'integer',
        'capacity_max' => 'integer',
        'years_active' => 'integer',
        'is_demo' => 'boolean',
        'verified_at' => 'datetime',
        'featured_until' => 'datetime',
        'rating_avg' => 'float',
        'rating_count' => 'integer',
        'response_hours' => 'integer',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(VendorCategory::class, 'category_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function areas(): HasMany
    {
        return $this->hasMany(VendorArea::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(VendorPackage::class)->orderBy('sort')->orderBy('id');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(VendorTag::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(VendorMedia::class)->orderBy('position');
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(VendorBlockedDate::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(VendorReview::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(VendorPromotion::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ACTIVE);
    }

    /** @return string[] */
    public function tagValues(string $kind): array
    {
        return $this->tags->where('kind', $kind)->pluck('value')->values()->all();
    }

    /** @return string[] region keys the vendor serves (home region included). */
    public function servedRegions(): array
    {
        $regions = $this->areas->pluck('region')->all();
        if ($this->region) {
            $regions[] = $this->region;
        }

        return array_values(array_unique($regions));
    }

    /** Unverified listing built from public information; the business never registered on SnapShare. */
    public function isIndexListing(): bool
    {
        return $this->listing_source === self::LISTING_PUBLIC_INDEX;
    }

    public function claimRequests(): HasMany
    {
        return $this->hasMany(VendorClaimRequest::class);
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }
}
