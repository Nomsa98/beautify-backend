<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Models\Reward;
use App\Services\RewardsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RewardsController extends Controller
{
    protected RewardsService $rewardsService;

    public function __construct(RewardsService $rewardsService)
    {
        $this->rewardsService = $rewardsService;
    }

    /**
     * Get rewards statistics
     */
    public function stats(): JsonResponse
    {
        $user = Auth::user();
        $stats = $this->rewardsService->getStats($user);

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Get or generate referral code
     */
    public function getReferralCode(): JsonResponse
    {
        $user = Auth::user();
        $code = $this->rewardsService->getReferralCode($user);
        $link = url('/register?ref=' . $code);

        return response()->json([
            'success' => true,
            'data' => [
                'code' => $code,
                'link' => $link
            ]
        ]);
    }

    /**
     * Get user's referrals
     */
    public function getReferrals(): JsonResponse
    {
        $user = Auth::user();
        
        $referrals = Referral::where('referrer_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($referral) {
                return [
                    'id' => $referral->id,
                    'referred_email' => $referral->referred_email,
                    'referred_name' => $referral->referred_name ?? 'Unknown',
                    'status' => $referral->status,
                    'reward_amount' => (float) $referral->reward_amount,
                    'created_at' => $referral->created_at->toISOString(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $referrals
        ]);
    }

    /**
     * Get user's rewards
     */
    public function getRewards(Request $request): JsonResponse
    {
        $user = Auth::user();
        
        $query = Reward::where('user_id', $user->id);

        // Filter by status if provided
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $rewards = $query->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($reward) {
                return [
                    'id' => $reward->id,
                    'type' => $reward->type,
                    'title' => $reward->title,
                    'description' => $reward->description,
                    'amount' => (float) $reward->amount,
                    'discount_percentage' => $reward->discount_percentage,
                    'status' => $reward->status,
                    'expires_at' => $reward->expires_at?->toISOString(),
                    'created_at' => $reward->created_at->toISOString(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $rewards
        ]);
    }

    /**
     * Use a reward
     */
    public function useReward(Request $request, Reward $reward): JsonResponse
    {
        $user = Auth::user();

        // Verify reward belongs to user
        if ($reward->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        // Check if reward is available
        if (!$reward->isAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'Reward is not available or has expired'
            ], 400);
        }

        // Use the reward
        $reward->use();

        return response()->json([
            'success' => true,
            'message' => 'Reward used successfully',
            'data' => [
                'id' => $reward->id,
                'status' => $reward->status,
                'used_at' => $reward->used_at->toISOString(),
            ]
        ]);
    }

    /**
     * Track referral (called during registration)
     */
    public function trackReferral(Request $request): JsonResponse
    {
        $request->validate([
            'referral_code' => 'required|string|exists:users,referral_code'
        ]);

        $user = Auth::user();
        $referral = $this->rewardsService->trackReferral($user, $request->referral_code);

        if (!$referral) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid referral code'
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Referral tracked successfully. You\'ve earned R50!',
            'data' => [
                'referral_id' => $referral->id,
                'reward_amount' => (float) $referral->reward_amount
            ]
        ]);
    }
}
