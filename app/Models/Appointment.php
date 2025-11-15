<?php

namespace App\Models;

use App\Traits\AuditTrailChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Appointment extends Model
{
    use HasFactory, AuditTrailChanges;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'service_id',
        'booking_reference',
        'staff_id',
        'service_name',
        'appointment_date',
        'appointment_time',
        'duration_minutes',
        'price',
        'status',
        'phone',
        'notes',
        'is_guest_booking',
        'confirmed_at',
        'cancelled_at',
        'cancellation_reason',
        'payment_method',
        'payment_status',
        'total_price',
        'discount_amount',
        'reward_id',
        'client_id',
        'total_amount',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'appointment_time' => 'string',
        'duration_minutes' => 'integer',
        'price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'is_guest_booking' => 'boolean',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /**
     * Alias for user relationship (for backward compatibility)
     * @return BelongsTo
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo
     */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopePending($query): mixed
    {
        return $query->where('status', 'pending');
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeConfirmed($query): mixed
    {
        return $query->where('status', 'confirmed');
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeToday($query): mixed
    {
        return $query->whereDate('appointment_date', today());
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeGuestBookings($query): mixed
    {
        return $query->where('is_guest_booking', true);
    }

    /**
     * Get payment method from payment relationship if exists
     */
    public function getPaymentMethodAttribute($value)
    {
        // If payment_method is set directly on appointment, use it
        if ($value) {
            return $value;
        }
        
        // Otherwise, get from payment relationship
        if ($this->relationLoaded('payment') && $this->payment) {
            return $this->payment->payment_method;
        }
        
        return null;
    }

    /**
     * Get payment status from payment relationship if exists
     */
    public function getPaymentStatusAttribute($value)
    {
        // If payment_status is set directly on appointment, use it
        if ($value) {
            return $value;
        }
        
        // Otherwise, get from payment relationship
        if ($this->relationLoaded('payment') && $this->payment) {
            return $this->payment->status;
        }
        
        return null;
    }
}
