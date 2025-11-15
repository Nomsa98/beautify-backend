<?php

namespace App\Models;

use App\Traits\AuditTrailChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Service extends Model
{
    use HasFactory, AuditTrailChanges;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'price',
        'duration_minutes',
        'category',
        'is_active',
        'image_url',
        'staff_required',
        'booking_buffer_minutes',
        'is_on_promotion',
        'promotion_price',
        'promotion_discount_percentage',
        'promotion_start_date',
        'promotion_end_date',
        'promotion_title',
        'promotion_description',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'duration_minutes' => 'integer',
        'is_active' => 'boolean',
        'booking_buffer_minutes' => 'integer',
        'is_on_promotion' => 'boolean',
        'promotion_price' => 'decimal:2',
        'promotion_discount_percentage' => 'integer',
        'promotion_start_date' => 'date',
        'promotion_end_date' => 'date',
    ];

    /**
     * Attributes that should be appended to model's array form
     */
    protected $appends = [];

    /**
     * @return BelongsTo
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return HasMany
     */
    public function userFavorites(): HasMany
    {
        return $this->hasMany(UserFavorite::class);
    }

    /**
     * Get all appointments for this service
     * @return HasMany
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeActive($query): mixed
    {
        return $query->where('is_active', true);
    }

    /**
     * @param $query
     * @param string $category
     * @return mixed
     */
    public function scopeByCategory($query, string $category): mixed
    {
        return $query->where('category', $category);
    }

    /**
     * Scope for promotional services
     */
    public function scopeOnPromotion($query): mixed
    {
        return $query->where('is_on_promotion', true)
                    ->where('promotion_start_date', '<=', now())
                    ->where('promotion_end_date', '>=', now());
    }

    /**
     * Check if service is currently on promotion
     */
    public function getIsCurrentlyOnPromotionAttribute(): bool
    {
        return $this->is_on_promotion &&
               $this->promotion_start_date <= now() &&
               $this->promotion_end_date >= now();
    }

    /**
     * Get formatted price with currency
     */
    public function getFormattedPriceAttribute(): string
    {
        return 'R' . number_format($this->price, 0);
    }

    /**
     * Get formatted promotion price with currency
     */
    public function getFormattedPromotionPriceAttribute(): ?string
    {
        return $this->promotion_price ? 'R' . number_format($this->promotion_price, 0) : null;
    }

    /**
     * Get effective price (promotion price if on promotion, otherwise regular price)
     */
    public function getEffectivePriceAttribute(): string
    {
        if ($this->is_currently_on_promotion && $this->promotion_price) {
            return $this->formatted_promotion_price;
        }
        return $this->formatted_price;
    }

    /**
     * Get formatted duration
     */
    public function getFormattedDurationAttribute(): string
    {
        $hours = floor($this->duration_minutes / 60);
        $minutes = $this->duration_minutes % 60;

        if ($hours > 0 && $minutes > 0) {
            return "{$hours}h {$minutes}min";
        } elseif ($hours > 0) {
            return "{$hours}h";
        } else {
            return "{$minutes}min";
        }
    }

    /**
     * Get promotion time remaining in seconds
     */
    public function getPromotionTimeRemainingAttribute(): ?int
    {
        if (!$this->is_currently_on_promotion || !$this->promotion_end_date) {
            return null;
        }

        $endDateTime = $this->promotion_end_date->endOfDay();
        $now = now();

        if ($endDateTime <= $now) {
            return 0;
        }

        return $now->diffInSeconds($endDateTime);
    }

    /**
     * Get formatted promotion time remaining
     */
    public function getPromotionTimeRemainingFormattedAttribute(): ?string
    {
        $seconds = $this->promotion_time_remaining;

        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        if ($days > 0) {
            return "{$days}d {$hours}h {$minutes}m";
        } elseif ($hours > 0) {
            return "{$hours}h {$minutes}m";
        } else {
            return "{$minutes}m";
        }
    }

    /**
     * Get image URL with fallback to default category image
     */
    public function getImageUrlWithFallbackAttribute(): string
    {
        if ($this->image_url) {
            return $this->image_url;
        }

        // Default images by category
        $defaultImages = [
            'Hair Services' => 'https://images.unsplash.com/photo-1560066984-138dadb4c035?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
            'Nail Services' => 'https://images.unsplash.com/photo-1604654894610-df63bc536371?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
            'Facial Treatments' => 'https://images.unsplash.com/photo-1570172619644-dfd03ed5d881?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
            'Body Treatments' => 'https://images.unsplash.com/photo-1544161515-4ab6ce6db874?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
            'Massage Therapy' => 'https://images.unsplash.com/photo-1544161515-4ab6ce6db874?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
            'Spa Packages' => 'https://images.unsplash.com/photo-1571019613454-1cb2f99b2d8b?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80',
        ];

        return $defaultImages[$this->category] ?? 'https://images.unsplash.com/photo-1560066984-138dadb4c035?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80';
    }
}
