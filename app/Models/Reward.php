<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reward extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'description',
        'amount',
        'discount_percentage',
        'status',
        'expires_at',
        'used_at',
        'appointment_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function isAvailable(): bool
    {
        return $this->status === 'available' && !$this->isExpired();
    }

    public function use(Appointment $appointment = null): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }

        $this->update([
            'status' => 'used',
            'used_at' => now(),
            'appointment_id' => $appointment?->id,
        ]);

        return true;
    }
}
