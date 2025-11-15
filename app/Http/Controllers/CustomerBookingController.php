<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Reward;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Services\NotificationService;

class CustomerBookingController extends Controller
{
    /**
     * Create a new booking for authenticated customer
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required|string',
            'message' => 'nullable|string|max:1000',
            'reward_id' => 'nullable|exists:rewards,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Get the selected service
            $service = Service::with('tenant')->findOrFail($request->service_id);
            $tenant = $service->tenant;

            // Calculate pricing
            $basePrice = $service->price;
            $discount = 0;
            $rewardUsed = null;

            // Check if customer is applying a reward
            if ($request->reward_id) {
                $reward = Reward::where('id', $request->reward_id)
                    ->where('user_id', $user->id)
                    ->where('status', 'available')
                    ->first();

                if ($reward) {
                    // Check if reward is not expired
                    if (!$reward->expires_at || $reward->expires_at > now()) {
                        $discount = min($reward->amount, $basePrice); // Discount can't exceed price
                        $rewardUsed = $reward;
                    }
                }
            }

            $finalPrice = max(0, $basePrice - $discount);

            // Create or get client record for this tenant
            $client = Client::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'email' => $user->email,
                ],
                [
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'is_active' => true,
                ]
            );

            // Generate unique booking reference
            $bookingReference = 'BK' . strtoupper(substr(uniqid(), -6));

            // Create appointment
            $appointment = Appointment::create([
                'user_id' => $user->id,
                'client_id' => $client->id,
                'tenant_id' => $tenant->id,
                'service_id' => $service->id,
                'service_name' => $service->name,
                'appointment_date' => $request->date,
                'appointment_time' => $request->time,
                'duration_minutes' => $service->duration_minutes,
                'price' => $basePrice,
                'discount_amount' => $discount,
                'total_price' => $finalPrice,
                'reward_id' => $request->reward_id,
                'phone' => $user->phone,
                'notes' => $request->message,
                'status' => 'pending',
                'is_guest_booking' => false,
                'booking_reference' => $bookingReference,
                'payment_method' => 'pending', // Will be set during payment
                'payment_status' => 'pending'
            ]);

            // Mark reward as used ONLY after successful booking
            if ($rewardUsed) {
                $rewardUsed->update([
                    'status' => 'used',
                    'used_at' => now(),
                    'appointment_id' => $appointment->id
                ]);
            }

            DB::commit();

            // Send notifications
            try {
                $notificationService = app(NotificationService::class);
                $notificationService->sendBookingConfirmation($appointment);
            } catch (\Exception $e) {
                \Log::error('Failed to send booking confirmation: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Booking created successfully',
                'data' => $appointment->load(['service', 'tenant', 'reward']),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Booking failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get available rewards for current user
     */
    public function getAvailableRewards(): JsonResponse
    {
        $user = Auth::user();

        $rewards = Reward::where('user_id', $user->id)
            ->where('status', 'available')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->orderBy('amount', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rewards
        ]);
    }
}
