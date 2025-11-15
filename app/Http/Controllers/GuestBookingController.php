<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Payment;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use App\Services\NotificationService;
use App\Services\PaystackService;

class GuestBookingController extends Controller
{
    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
            'service_id' => 'required|exists:services,id',
            'tenant_id' => 'required|exists:tenants,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required|string',
            'message' => 'nullable|string|max:1000',
            'payment_method_id' => 'required|exists:payment_methods,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();
            
            // Get the selected service and tenant
            $service = Service::with('tenant')->findOrFail($request->service_id);
            $tenant = $service->tenant;

            // Create or get guest user
            $guestUser = User::firstOrCreate(
                ['email' => $request->email],
                [
                    'name' => $request->name,
                    'password' => bcrypt('guest-' . time()),
                    'email_verified_at' => now(),
                ]
            );

            if (!$guestUser->hasRole('Guest')) {
                $guestRole = Role::where('name', 'Guest')->first();
                if ($guestRole) {
                    $guestUser->assignRole($guestRole);
                }
            }

            // Get payment method
            $paymentMethod = \App\Models\PaymentMethod::findOrFail($request->payment_method_id);
            $basePrice = $service->price;
            $fee = $paymentMethod->calculateTotalFee($basePrice);
            $totalAmount = $basePrice + $fee;
            
            // Generate unique reference
            $reference = PaystackService::generateReference();
            
            // Store booking data for later
            $bookingData = [
                'user_id' => $guestUser->id,
                'user_name' => $guestUser->name,
                'user_email' => $guestUser->email,
                'user_phone' => $request->phone,
                'tenant_id' => $tenant->id,
                'service_id' => $service->id,
                'service_name' => $service->name,
                'date' => $request->date,
                'time' => $request->time,
                'message' => $request->message,
                'duration_minutes' => $service->duration_minutes,
                'base_price' => $basePrice,
                'fee' => $fee,
                'total_price' => $totalAmount,
            ];
            
            // Create payment record
            $payment = Payment::create([
                'appointment_id' => null, // Will be set after booking created
                'user_id' => $guestUser->id,
                'amount' => $totalAmount,
                'payment_method' => $paymentMethod->type,
                'status' => 'pending',
                'transaction_reference' => $reference,
                'payment_gateway_response' => ['booking_data' => $bookingData],
            ]);
            
            // Handle based on payment method
            if ($paymentMethod->type === 'card') {
                // Card: Pay FIRST, book AFTER payment succeeds
                $paystackService = app(PaystackService::class);
                $paystackResponse = $paystackService->initializeTransaction([
                    'email' => $guestUser->email,
                    'amount' => $totalAmount,
                    'reference' => $reference,
                    'callback_url' => config('app.url') . '/api/guest/payment-callback?reference=' . $reference,
                    'metadata' => array_merge($bookingData, [
                        'payment_id' => $payment->id,
                        'is_guest' => true,
                    ]),
                ]);
                
                if ($paystackResponse['status']) {
                    DB::commit();
                    return response()->json([
                        'success' => true,
                        'payment_method' => 'card',
                        'authorization_url' => $paystackResponse['data']['authorization_url'],
                        'reference' => $reference,
                        'message' => 'Redirecting to payment gateway...',
                        'base_amount' => $basePrice,
                        'fee' => $fee,
                        'total_amount' => $totalAmount,
                    ]);
                } else {
                    throw new \Exception('Failed to initialize payment gateway');
                }
            } else {
                // Cash: Book FIRST, pay LATER at salon
                $bookingReference = 'BK' . strtoupper(substr(uniqid(), -6));
                
                // Create or get client record for this tenant
                $client = Client::firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'email' => $guestUser->email,
                    ],
                    [
                        'name' => $guestUser->name,
                        'phone' => $request->phone,
                        'is_active' => true,
                    ]
                );
                
                $appointment = Appointment::create([
                    'user_id' => $guestUser->id,
                    'client_id' => $client->id,
                    'tenant_id' => $tenant->id,
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                    'appointment_date' => $request->date,
                    'appointment_time' => $request->time,
                    'duration_minutes' => $service->duration_minutes,
                    'price' => $basePrice,
                    'total_price' => $totalAmount,
                    'phone' => $request->phone,
                    'notes' => $request->message,
                    'status' => 'pending',
                    'is_guest_booking' => true,
                    'booking_reference' => $bookingReference,
                    'payment_method' => $paymentMethod->name,
                    'payment_status' => 'pending'
                ]);
                
                // Update payment with appointment ID
                $payment->update(['appointment_id' => $appointment->id]);

                // Send notifications
                $notificationService = app(NotificationService::class);
                
                try {
                    $notificationService->sendBookingConfirmation($appointment);
                } catch (\Exception $e) {
                    \Log::error('Failed to send booking confirmation email: ' . $e->getMessage());
                }
                
                try {
                    $notificationService->notifyStaffNewBooking($appointment);
                } catch (\Exception $e) {
                    \Log::error('Failed to send staff notification email: ' . $e->getMessage());
                }

                DB::commit();
                
                return response()->json([
                    'success' => true,
                    'payment_method' => 'cash',
                    'message' => 'Booking request submitted successfully!',
                    'booking_id' => $appointment->id,
                    'booking_reference' => $bookingReference,
                    'appointment' => [
                        'service' => $appointment->service_name,
                        'tenant' => $tenant->name,
                        'date' => $appointment->appointment_date,
                        'time' => $appointment->appointment_time,
                        'price' => $appointment->price,
                        'duration' => $appointment->duration_minutes,
                        'status' => $appointment->status,
                    ]
                ], 201);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Failed to submit booking request. Please try again.',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }


    /**
     * @return JsonResponse
     */
    public function getServices(): JsonResponse
    {
        try {
            // Get services from all active tenants
            $services = Service::with('tenant')
                ->active()
                ->orderBy('category')
                ->orderBy('name')
                ->get()
                ->map(function ($service) {
                    // Get review statistics
                    $reviewStats = \App\Models\Review::where('service_id', $service->id)
                        ->where('is_approved', true)
                        ->selectRaw('AVG(overall_rating) as avg_rating, COUNT(*) as total_reviews')
                        ->first();
                    
                    return [
                        'id' => $service->id,
                        'name' => $service->name,
                        'price' => $service->formatted_price,
                        'effective_price' => $service->effective_price,
                        'promotion_price' => $service->formatted_promotion_price,
                        'duration' => $service->formatted_duration,
                        'description' => $service->description,
                        'category' => $service->category,
                        'tenant_id' => $service->tenant_id,
                        'tenant_name' => $service->tenant->name,
                        'image_url' => $service->image_url_with_fallback,
                        'is_on_promotion' => $service->is_on_promotion,
                        'is_currently_on_promotion' => $service->is_currently_on_promotion,
                        'promotion_title' => $service->promotion_title,
                        'promotion_description' => $service->promotion_description,
                        'promotion_discount_percentage' => $service->promotion_discount_percentage,
                        'promotion_start_date' => $service->promotion_start_date?->format('Y-m-d'),
                        'promotion_end_date' => $service->promotion_end_date?->format('Y-m-d'),
                        'promotion_time_remaining' => $service->promotion_time_remaining,
                        'promotion_time_remaining_formatted' => $service->promotion_time_remaining_formatted,
                        'average_rating' => $reviewStats->avg_rating ? round($reviewStats->avg_rating, 1) : null,
                        'total_reviews' => $reviewStats->total_reviews ?? 0,
                    ];
                })
                ->groupBy('category');

            return response()->json([
                'services' => $services,
                'categories' => $services->keys(),
                'success' => true
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch services',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
                'success' => false
            ], 500);
        }
    }

    /**
     * Get available time slots for a specific date and tenant
     * @param Request $request
     * @return JsonResponse
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date|after_or_equal:today',
            'tenant_id' => 'required|exists:tenants,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid parameters',
                'errors' => $validator->errors()
            ], 422);
        }

        $date = $request->date;
        $tenantId = $request->tenant_id;
        
        // Get all booked appointments for the date and tenant
        $bookedSlots = Appointment::where('appointment_date', $date)
            ->where('tenant_id', $tenantId)
            ->where('status', '!=', 'cancelled')
            ->pluck('appointment_time')
            ->toArray();

        // Define all possible time slots
        $allSlots = [
            '09:00', '09:30', '10:00', '10:30', '11:00', '11:30',
            '12:00', '12:30', '14:00', '14:30', '15:00', '15:30',
            '16:00', '16:30', '17:00', '17:30'
        ];

        // Filter out booked slots
        $availableSlots = array_diff($allSlots, $bookedSlots);

        return response()->json([
            'date' => $date,
            'tenant_id' => $tenantId,
            'available_slots' => array_values($availableSlots),
            'booked_slots' => $bookedSlots
        ]);
    }

    /**
     * Handle payment callback from Paystack - verify and redirect
     */
    public function handlePaymentCallback(Request $request)
    {
        $reference = $request->reference ?? $request->query('reference');
        
        if (!$reference) {
            return redirect(config('app.frontend_url') . '/?error=no_reference');
        }
        
        try {
            $paystackService = app(PaystackService::class);
            
            // Verify payment with Paystack
            $response = $paystackService->verifyTransaction($reference);
            
            if (!$response['status'] || $response['data']['status'] !== 'success') {
                return redirect(config('app.frontend_url') . '/?error=payment_failed');
            }
            
            // Find payment record
            $payment = \App\Models\Payment::where('transaction_reference', $reference)->first();
            
            if (!$payment) {
                return redirect(config('app.frontend_url') . '/?error=payment_not_found');
            }
            
            // Check if booking already created
            if ($payment->appointment_id) {
                $appointment = $payment->appointment;
                return redirect(config('app.frontend_url') . '/booking-confirmation?ref=' . $appointment->booking_reference);
            }
            
            DB::beginTransaction();
            
            // Get booking data from payment
            $bookingData = $payment->payment_gateway_response['booking_data'] ?? null;
            
            if (!$bookingData) {
                throw new \Exception('Booking data not found');
            }
            
            // Create booking
            $bookingReference = 'BK' . strtoupper(substr(uniqid(), -6));
            $user = $payment->user;
            
            // Create or get client record for this tenant
            $client = Client::firstOrCreate(
                [
                    'tenant_id' => $bookingData['tenant_id'],
                    'email' => $user->email,
                ],
                [
                    'name' => $user->name,
                    'phone' => $bookingData['user_phone'],
                    'is_active' => true,
                ]
            );
            
            $appointment = Appointment::create([
                'user_id' => $user->id,
                'client_id' => $client->id,
                'tenant_id' => $bookingData['tenant_id'],
                'service_id' => $bookingData['service_id'],
                'service_name' => $bookingData['service_name'],
                'appointment_date' => $bookingData['date'],
                'appointment_time' => $bookingData['time'],
                'duration_minutes' => $bookingData['duration_minutes'],
                'price' => $bookingData['base_price'],
                'total_price' => $bookingData['total_price'],
                'phone' => $bookingData['user_phone'],
                'notes' => $bookingData['message'],
                'status' => 'pending',
                'is_guest_booking' => true,
                'booking_reference' => $bookingReference,
                'payment_method' => 'Card',
                'payment_status' => 'paid'
            ]);
            
            // Update payment
            $payment->update([
                'appointment_id' => $appointment->id,
                'status' => 'completed',
                'paid_at' => now(),
                'payment_gateway_response' => $response['data'],
            ]);
            
            // Send notifications
            $notificationService = app(NotificationService::class);
            
            try {
                $notificationService->sendBookingConfirmation($appointment);
            } catch (\Exception $e) {
                \Log::error('Booking confirmation email failed: ' . $e->getMessage());
            }
            
            try {
                $notificationService->notifyStaffNewBooking($appointment);
            } catch (\Exception $e) {
                \Log::error('Staff notification email failed: ' . $e->getMessage());
            }
            
            DB::commit();
            
            // Redirect to confirmation page
            return redirect(config('app.frontend_url') . '/booking-confirmation?ref=' . $bookingReference);
            
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Payment callback error: ' . $e->getMessage());
            return redirect(config('app.frontend_url') . '/?error=booking_failed');
        }
    }

    /**
     * Get booking details by reference number
     * @param string $reference
     * @return JsonResponse
     */
    public function getBookingByReference(string $reference): JsonResponse
    {
        try {
            $appointment = Appointment::with(['user', 'tenant', 'service'])
                ->where('booking_reference', $reference)
                ->first();

            if (!$appointment) {
                return response()->json([
                    'message' => 'Booking not found. Please check your reference number.',
                    'success' => false
                ], 404);
            }

            return response()->json([
                'booking' => [
                    'id' => $appointment->id,
                    'booking_reference' => $appointment->booking_reference,
                    'name' => $appointment->user->name,
                    'email' => $appointment->user->email,
                    'phone' => $appointment->phone,
                    'service_name' => $appointment->service_name,
                    'tenant_name' => $appointment->tenant->name,
                    'date' => $appointment->appointment_date,
                    'time' => $appointment->appointment_time,
                    'status' => $appointment->status,
                    'message' => $appointment->notes,
                    'price' => $appointment->price,
                    'duration_minutes' => $appointment->duration_minutes,
                    'created_at' => $appointment->created_at->toISOString(),
                    'updated_at' => $appointment->updated_at->toISOString(),
                ],
                'success' => true
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch booking details',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
                'success' => false
            ], 500);
        }
    }
}
