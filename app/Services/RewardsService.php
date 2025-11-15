<?php

namespace App\Services;

use App\Models\User;
use App\Models\Referral;
use App\Models\Reward;
use App\Models\LoyaltyPoint;
use App\Models\Wallet;
use Illuminate\Support\Str;

class RewardsService
{
    /**
     * Generate unique referral code for user
     */
    public function generateReferralCode(User $user): string
    {
        do {
            $code = 'SALON' . strtoupper(substr($user->email, 0, 3)) . strtoupper(Str::random(4));
        } while (User::where('referral_code', $code)->exists());

        $user->update(['referral_code' => $code]);

        return $code;
    }

    /**
     * Get or create referral code for user
     */
    public function getReferralCode(User $user): string
    {
        if ($user->referral_code) {
            return $user->referral_code;
        }

        return $this->generateReferralCode($user);
    }

    /**
     * Track a referral when someone uses a referral code
     */
    public function trackReferral(User $referredUser, string $referralCode): ?Referral
    {
        $referrer = User::where('referral_code', $referralCode)->first();

        if (!$referrer || $referrer->id === $referredUser->id) {
            return null;
        }

        // Update referred user
        $referredUser->update(['referred_by' => $referrer->id]);

        // Create referral record
        $referral = Referral::create([
            'referrer_id' => $referrer->id,
            'referred_user_id' => $referredUser->id,
            'referred_email' => $referredUser->email,
            'referred_name' => $referredUser->name,
            'referral_code' => $referralCode,
            'status' => 'pending',
            'reward_amount' => 50.00,
        ]);

        // Give immediate reward to referred user
        $this->createReward(
            $referredUser,
            'referral',
            'Welcome Bonus',
            'Thank you for joining! Enjoy R50 off your first booking.',
            50.00,
            now()->addMonths(6)
        );

        return $referral;
    }

    /**
     * Complete referral when referred user makes first booking
     */
    public function completeReferral(User $referredUser): void
    {
        $referral = Referral::where('referred_user_id', $referredUser->id)
            ->where('status', 'pending')
            ->first();

        if (!$referral) {
            return;
        }

        $referral->markCompleted();

        // Create reward for referrer
        $this->createReward(
            $referral->referrer,
            'referral',
            'Referral Bonus',
            "Earned from referring {$referredUser->name}",
            50.00,
            now()->addMonths(6)
        );

        // Credit wallet
        $this->creditWallet($referral->referrer, 50.00, 'Referral bonus');

        $referral->markRewarded();
    }

    /**
     * Award loyalty points for a booking
     */
    public function awardLoyaltyPoints(User $user, float $amount, int $appointmentId): int
    {
        // 1 point per R10 spent
        $points = (int) floor($amount / 10);

        if ($points > 0) {
            LoyaltyPoint::awardPoints(
                $user->id,
                $points,
                'booking',
                "Earned from booking (R{$amount})",
                $appointmentId
            );
        }

        return $points;
    }

    /**
     * Create a reward
     */
    public function createReward(
        User $user,
        string $type,
        string $title,
        string $description,
        float $amount = 0,
        $expiresAt = null,
        int $discountPercentage = null
    ): Reward {
        return Reward::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'description' => $description,
            'amount' => $amount,
            'discount_percentage' => $discountPercentage,
            'status' => 'available',
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * Get rewards statistics for user
     */
    public function getStats(User $user): array
    {
        $referrals = Referral::where('referrer_id', $user->id)->get();
        $rewards = Reward::where('user_id', $user->id)->get();
        $loyaltyPoints = LoyaltyPoint::getUserBalance($user->id);

        $pendingRewards = $rewards->where('status', 'available')->sum('amount');
        $lifetimeSavings = $rewards->where('status', 'used')->sum('amount');

        return [
            'total_referrals' => $referrals->count(),
            'pending_rewards' => (float) $pendingRewards,
            'lifetime_savings' => (float) $lifetimeSavings,
            'loyalty_points' => $loyaltyPoints,
            'available_rewards' => $rewards->where('status', 'available')->count(),
        ];
    }

    /**
     * Credit user wallet
     */
    private function creditWallet(User $user, float $amount, string $description): void
    {
        $wallet = Wallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0, 'currency' => 'ZAR', 'is_active' => true]
        );

        $wallet->credit($amount, $description);
    }

    /**
     * Create birthday reward for user
     */
    public function createBirthdayReward(User $user): ?Reward
    {
        // Check if user already has birthday reward this year
        $existingReward = Reward::where('user_id', $user->id)
            ->where('type', 'birthday')
            ->whereYear('created_at', now()->year)
            ->first();

        if ($existingReward) {
            return null;
        }

        return $this->createReward(
            $user,
            'birthday',
            'Birthday Special',
            'Happy Birthday! Enjoy 25% off any service',
            0,
            now()->endOfMonth(),
            25
        );
    }

    /**
     * Expire old rewards
     */
    public function expireOldRewards(): int
    {
        return Reward::where('status', 'available')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }
}
