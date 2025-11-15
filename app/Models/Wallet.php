<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    protected $fillable = [
        'user_id',
        'balance',
        'currency',
        'is_active',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    // Methods
    public function credit(float $amount, string $description, ?int $appointmentId = null, ?int $paymentMethodId = null): WalletTransaction
    {
        $balanceBefore = $this->balance;
        $this->balance += $amount;
        $this->save();

        return $this->transactions()->create([
            'user_id' => $this->user_id,
            'type' => 'credit',
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $this->balance,
            'description' => $description,
            'reference' => $this->generateReference(),
            'status' => 'completed',
            'appointment_id' => $appointmentId,
            'payment_method_id' => $paymentMethodId,
        ]);
    }

    public function debit(float $amount, string $description, ?int $appointmentId = null, ?int $paymentMethodId = null): WalletTransaction
    {
        if ($this->balance < $amount) {
            throw new \Exception('Insufficient balance');
        }

        $balanceBefore = $this->balance;
        $this->balance -= $amount;
        $this->save();

        return $this->transactions()->create([
            'user_id' => $this->user_id,
            'type' => 'debit',
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $this->balance,
            'description' => $description,
            'reference' => $this->generateReference(),
            'status' => 'completed',
            'appointment_id' => $appointmentId,
            'payment_method_id' => $paymentMethodId,
        ]);
    }

    public function hasBalance(float $amount): bool
    {
        return $this->balance >= $amount;
    }

    private function generateReference(): string
    {
        return 'TXN-' . strtoupper(uniqid()) . '-' . time();
    }

    public function getFormattedBalanceAttribute(): string
    {
        return 'R' . number_format($this->balance, 2);
    }
}
