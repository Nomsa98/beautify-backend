<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var string[]
     */
    protected $fillable = [
        'license_id',
        'name',
        'email',
        'address',
        'phone',
        'description',
        'operating_hours',
        'extra_license_count',
        'license_status',
        'approval_status',
        'rejection_reason',
        'approved_at',
        'approved_by',
        'business_description',
        'business_license',
        'tax_id',
        'verification_documents',
        'is_active',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'verification_documents' => 'array',
        'operating_hours' => 'array',
        'is_active' => 'boolean',
    ];
    /**
     * @return HasMany
     */
    public function licenseAllocations(): HasMany
    {
        return $this->hasMany(TenantLicenseAllocation::class);
    }

    /**
     * @return mixed
     */
    public function totalAllowedUsers(): mixed
    {
        return $this->license->user_limit + $this->extra_license_count;
    }

    /**
     * @return mixed
     */
    public function currentUserCount(): mixed
    {
        return $this->users()->count();
    }

    /**
     * @return bool
     */
    public function isUnderLicenseLimit(): bool
    {
        return $this->currentUserCount() < $this->totalAllowedUsers();
    }

    /**
     * @return HasMany
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the owner (first user with Owner role) of the tenant
     * 
     * @return HasOne
     */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)
            ->whereHas('roles', function ($query) {
                $query->where('name', 'Owner');
            })
            ->oldest();
    }

    /**
     * Get the license associated with the tenant
     * 
     * @return BelongsTo
     */
    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    /**
     * Get the user who approved this tenant
     * 
     * @return BelongsTo
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany
     */
    public function licenseRequests(): HasMany
    {
        return $this->hasMany(LicenseRequest::class);
    }

    /**
     * @return HasMany
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Scope for active tenants
     */
    public function scopeActive($query)
    {
        return $query->whereNull('deleted_at');
    }

}
