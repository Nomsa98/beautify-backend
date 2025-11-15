<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPoint extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'points',
        'source',
        'description',
        'appointment_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public static function getUserBalance(int $userId): int
    {
        return self::where('user_id', $userId)->sum('points');
    }

    public static function awardPoints(int $userId, int $points, string $source, string $description = null, int $appointmentId = null): self
    {
        return self::create([
            'user_id' => $userId,
            'points' => $points,
            'source' => $source,
            'description' => $description,
            'appointment_id' => $appointmentId,
        ]);
    }
}
