<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Reward;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\NotificationService;

class BookingPaymentController extends Controller
{
    protected $paystackService;

    public function __construct(PaystackService $paystackService)
    {
        $this->paystackService = $paystackService;
    }

    /**
     * Initialize booking with payment
     * For card payments: Pay first, book after
     * For other payments: Book first, pay later/now
     */
    public function initializeBookingPayment(Request $request): JsonResponse
    {
        $user = Auth::user();
        
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required|string',
            'message' => 'nullable|string',
            'reward_id' => 'nullable|exists:rewards,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'staff_id' => 'nullable|exists:users,id',
        ]);
        
        try {
            DB::beginTransaction();
            
            // Get service and payment method
            $service = Service::with('tenant')->findOrFail($request->service_id);
            $paymentMethod = PaymentMethod::findOrFail($request->payment_method_id);
            
            // Calculate pricing
            $basePrice = $service->price;
            $discount = 0;
            $reward = null;
            
            if ($request->reward_id) {
                $reward = Reward::where('id', $request->reward_id)
                    ->where('user_id', $user->id)
                    ->where('status', 'available')
                    ->first();
                
                if ($reward && (!$reward->expires_at || $reward->expires_at > now())) {
                    $discount = min($reward->amount, $basePrice);
                }
            }
            
            $finalPrice = max(0, $basePrice - $discount);
            $fee = $paymentMethod->calculateTotalFee($finalPrice);
            $totalAmount = $finalPrice + $fee;
            
            // Store booking data
            $bookingData = [
                'service_id' => $service->id,
                'service_name' => $service->name ?? 'Service',
                'tenant_id' => $service->tenant_id,
                'date' => $request->date,
                'time' => $request->time,
                'message' => $request->message,
                'staff_id' => $request->staff_id,
                'reward_id' => $request->reward_id,
                'base_price' => $basePrice,
                'discount' => $discount,
                'final_price' => $finalPrice,
                'duration_minutes' => $service->duration_minutes ?? 60,
            ];
            
            // Generate reference
            $reference = PaystackService::generateReference();
            
            // Create payment record
            $payment = Payment::create([
                'appointment_id' => null, // Will be set after booking created
                'user_id' => $user->id,
                'amount' => $totalAmount,
                'payment_method' => $paymentMethod->type, // Store type (card, cash, wallet) not name
                'status' => 'pending',
                'transaction_reference' => $reference,
                'payment_gateway_response' => ['booking_data' => $bookingData],
            ]);
            
            $response = [];
            
            switch ($paymentMethod->type) {
                case 'card':
                    // Card: Pay FIRST, book AFTER payment succeeds
                    $paystackResponse = $this->paystackService->initializeTransaction([
                        'email' => $user->email,
                        'amount' => $totalAmount,
                        'reference' => $reference,
                        'callback_url' => config('app.frontend_url') . '/payment/callback',
                        'metadata' => array_merge($bookingData, [
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'payment_id' => $payment->id,
                            'base_amount' => $finalPrice,
                            'fee' => $fee,
                        ]),
                    ]);
                    
                    if ($paystackResponse['status']) {
                        $response = [
                            'success' => true,
                            'payment_method' => 'card',
                            'authorization_url' => $paystackResponse['data']['authorization_url'],
                            'reference' => $reference,
                            'message' => 'Redirecting to payment gateway...',
                            'base_amount' => $finalPrice,
                            'fee' => $fee,
                            'total_amount' => $totalAmount,
                        ];
                    } else {
                        throw new \Exception('Failed to initialize payment gateway');
                    }
                    break;
                    
                case 'wallet':
                    // Wallet: Pay FIRST, book AFTER
                    $wallet = $user->wallet;
                    if (!$wallet || $wallet->balance < $totalAmount) {
                        throw new \Exception('Insufficient wallet balance. Please add funds to your wallet.');
                    }
                    
                    // Deduct from wallet
                    $wallet->decrement('balance', $totalAmount);
                    $wallet->transactions()->create([
                        'amount' => -$totalAmount,
                        'type' => 'debit',
                        'description' => "Payment for {$service->name}",
                        'balance_after' => $wallet->balance,
                    ]);
                    
                    // Create booking NOW (payment succeeded)
                    $appointment = $this->createBooking($bookingData, $user);
                    
                    // Update payment
                    $payment->update([
                        'appointment_id' => $appointment->id,
                        'status' => 'completed',
                        'paid_at' => now(),
                    ]);
                    
                    $appointment->update(['payment_status' => 'paid']);
                    
                    // Mark reward as used
                    if ($reward) {
                        $reward->update([
                            'status' => 'used',
                            'used_at' => now(),
                            'appointment_id' => $appointment->id,
                        ]);
                    }
                    
                    // Send notification
                    try {
                        app(NotificationService::class)->sendBookingConfirmation($appointment);
                    } catch (\Exception $e) {
                        \Log::error('Notification failed: ' . $e->getMessage());
                    }
                    
                    $response = [
                        'success' => true,
                        'payment_method' => 'wallet',
                        'message' => 'Payment successful! Booking confirmed.',
                        'appointment' => $appointment->load('service', 'tenant'),
                        'wallet_balance' => $wallet->balance,
                    ];
                    break;
                    
                case 'cash':
                default:
                    // Cash/Other: Book FIRST, pay LATER
                    $appointment = $this->createBooking($bookingData, $user);
                    
                    $payment->update([
                        'appointment_id' => $appointment->id,
                    ]);
                    
                    // Mark reward as used
                    if ($reward) {
                        $reward->update([
                            'status' => 'used',
                            'used_at' => now(),
                            'appointment_id' => $appointment->id,
                        ]);
                    }
                    
                    // Send notification
                    try {
                        app(NotificationService::class)->sendBookingConfirmation($appointment);
                    } catch (\Exception $e) {
                        \Log::error('Notification failed: ' . $e->getMessage());
                    }
                    
                    $response = [
                        'success' => true,
                        'payment_method' => $paymentMethod->type,
                        'message' => $paymentMethod->description,
                        'appointment' => $appointment->load('service', 'tenant'),
                    ];
                    break;
            }
            
            DB::commit();
            return response()->json($response);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle payment callback - CREATE BOOKING if payment succeeded
     */
    public function handleCallback(Request $request): JsonResponse
    {
        $reference = $request->reference;
        
        if (!$reference) {
            return response()->json([
                'success' => false,
                'message' => 'No payment reference provided'
            ], 400);
        }
        
        try {
            // Verify with Paystack
            $response = $this->paystackService->verifyTransaction($reference);
            
            if (!$response['status'] || $response['data']['status'] !== 'success') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment verification failed. Please try again.'
                ], 400);
            }
            
            // Find payment record
            $payment = Payment::where('transaction_reference', $reference)->first();
            
            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment record not found'
                ], 404);
            }
            
            // Check if booking already created
            if ($payment->appointment_id) {
                return response()->json([
                    'success' => true,
                    'message' => 'Booking already confirmed',
                    'appointment' => $payment->appointment->load('service', 'tenant'),
                ]);
            }
            
            DB::beginTransaction();
            
            // Get booking data from payment metadata
            $bookingData = $payment->payment_gateway_response['booking_data'] ?? null;
            
            if (!$bookingData) {
                throw new \Exception('Booking data not found in payment record');
            }
            
            // CREATE BOOKING NOW (payment succeeded!)
            $user = $payment->user;
            $appointment = $this->createBooking($bookingData, $user);
            
            // Update payment
            $payment->update([
                'appointment_id' => $appointment->id,
                'status' => 'completed',
                'paid_at' => now(),
                'payment_gateway_response' => $response['data'],
            ]);
            
            // Update appointment
            $appointment->update([
                'payment_status' => 'paid',
            ]);
            
            // Mark reward as used
            if ($bookingData['reward_id']) {
                Reward::where('id', $bookingData['reward_id'])->update([
                    'status' => 'used',
                    'used_at' => now(),
                    'appointment_id' => $appointment->id,
                ]);
            }
            
            // Send notifications
            $notificationService = app(NotificationService::class);
            
            try {
                $notificationService->sendBookingConfirmation($appointment);
            } catch (\Exception $e) {
                \Log::error('Booking confirmation notification failed: ' . $e->getMessage());
            }
            
            // Notify staff of new booking
            try {
                $notificationService->notifyStaffNewBooking($appointment);
            } catch (\Exception $e) {
                \Log::error('Staff notification failed: ' . $e->getMessage());
            }
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Payment verified successfully! Your booking is confirmed.',
                'appointment' => $appointment->load('service', 'tenant', 'reward'),
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Booking creation failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create booking from payment data
     */
    private function createBooking(array $bookingData, $user)
    {
        $bookingReference = 'BK' . strtoupper(substr(uniqid(), -6));
        
        // Check if this is a guest booking
        $isGuest = $bookingData['is_guest'] ?? false;
        
        // Create or get client record for this tenant
        $client = \App\Models\Client::firstOrCreate(
            [
                'tenant_id' => $bookingData['tenant_id'],
                'email' => $user->email,
            ],
            [
                'name' => $user->name,
                'phone' => $user->phone ?? $bookingData['user_phone'] ?? null,
                'is_active' => true,
            ]
        );
        
        \Log::info('BookingPaymentController: Client created/found', [
            'client_id' => $client->id,
            'was_recently_created' => $client->wasRecentlyCreated,
            'booking_reference' => $bookingReference
        ]);
        
        return Appointment::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'tenant_id' => $bookingData['tenant_id'],
            'service_id' => $bookingData['service_id'],
            'service_name' => $bookingData['service_name'],
            'staff_id' => $bookingData['staff_id'] ?? null,
            'appointment_date' => $bookingData['date'],
            'appointment_time' => $bookingData['time'],
            'duration_minutes' => $bookingData['duration_minutes'],
            'price' => $bookingData['base_price'],
            'discount_amount' => $bookingData['discount'] ?? 0,
            'total_price' => $bookingData['total_price'] ?? $bookingData['final_price'] ?? $bookingData['base_price'],
            'reward_id' => $bookingData['reward_id'] ?? null,
            'phone' => $bookingData['user_phone'] ?? $user->phone,
            'notes' => $bookingData['message'],
            'status' => 'pending',
            'booking_reference' => $bookingReference,
            'payment_status' => 'pending',
            'is_guest_booking' => $isGuest,
        ]);
    }
}
