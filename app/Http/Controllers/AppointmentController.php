<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Service;
use App\Models\Appointment;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Validator;
use Illuminate\Contracts\Routing\ResponseFactory;
use App\Services\NotificationService;

class AppointmentController extends Controller
{
    /**
     * @param Request $request
     * @return ResponseFactory|Application|Response
     */
    public function index(Request $request): Application|Response|ResponseFactory
    {
        $user = Auth::user();

        $query = Appointment::with(['user', 'service', 'staff', 'payment'])
            ->where('tenant_id', $user->tenant_id);

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('date_from')) {
            $query->whereDate('appointment_date', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->whereDate('appointment_date', '<=', $request->date_to);
        }

        if ($user->hasRole(['Staff', 'Receptionist']) && !$user->hasRole(['Admin', 'Owner', 'Manager'])) {
            $query->where('staff_id', $user->id);
        }

        // Filter by assigned staff
        if ($request->has('staff_id') && $request->staff_id !== 'all') {
            $query->where('staff_id', $request->staff_id);
        }

        $appointments = $query->orderBy('appointment_date', 'desc')
            ->orderBy('appointment_time', 'asc')
            ->paginate(20);

        return $this->json($appointments->toArray());
    }

    /**
     * @return ResponseFactory|Application|Response
     */
    public function statistics(): Application|Response|ResponseFactory
    {
        $user = Auth::user();
        $today = Carbon::today();

        $baseQuery = Appointment::where('tenant_id', $user->tenant_id);

        // If staff member, only show their appointments
        if ($user->hasRole(['Staff', 'Receptionist']) && !$user->hasRole(['Admin', 'Owner', 'Manager'])) {
            $baseQuery->where('staff_id', $user->id);
        }

        $stats = [
            'today_appointments' => (clone $baseQuery)->whereDate('appointment_date', $today)->count(),
            'pending_appointments' => (clone $baseQuery)->where('status', 'pending')->count(),
            'confirmed_appointments' => (clone $baseQuery)->where('status', 'confirmed')->count(),
            'completed_appointments' => (clone $baseQuery)->where('status', 'completed')->count(),
            'cancelled_appointments' => (clone $baseQuery)->where('status', 'cancelled')->count(),
            'this_week_revenue' => (clone $baseQuery)
                ->where('status', 'completed')
                ->whereBetween('appointment_date', [
                    $today->startOfWeek(),
                    $today->copy()->endOfWeek()
                ])
                ->sum('price'),
            'upcoming_appointments' => (clone $baseQuery)
                ->whereDate('appointment_date', '>=', $today)
                ->whereIn('status', ['pending', 'confirmed'])
                ->count()
        ];

        return $this->json($stats);
    }

    /**
     * Update appointment status
     */
    public function updateStatus(Request $request, Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        // Check if user can manage this appointment
        if (!$user->hasRole(['Admin', 'Owner', 'Manager']) &&
            $appointment->staff_id !== $user->id &&
            !$user->hasRole('Receptionist')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this appointment'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,confirmed,in_progress,completed,cancelled,no_show',
            'notes' => 'nullable|string|max:1000',
            'cancellation_reason' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $appointment->status = $request->status;

        if ($request->has('notes')) {
            $appointment->notes = $request->notes;
        }

        // Store old status for notification
        $oldStatus = $appointment->getOriginal('status');

        // Handle status-specific updates
        switch ($request->status) {
            case 'confirmed':
                $appointment->confirmed_at = now();
                break;
            case 'completed':
                // Check if this is user's first completed booking and complete referral
                $isFirstBooking = Appointment::where('user_id', $appointment->user_id)
                    ->where('status', 'completed')
                    ->where('id', '!=', $appointment->id)
                    ->count() === 0;
                
                if ($isFirstBooking) {
                    $user = User::find($appointment->user_id);
                    
                    if ($user) {
                        $rewardsService = app(\App\Services\RewardsService::class);
                        $rewardsService->completeReferral($user);
                        
                        // Award loyalty points for the booking
                        if ($appointment->total_price) {
                            $rewardsService->awardLoyaltyPoints(
                                $user,
                                $appointment->total_price,
                                $appointment->id
                            );
                        }
                    }
                }
                break;
            case 'cancelled':
                $appointment->cancelled_at = now();
                if ($request->has('cancellation_reason')) {
                    $appointment->cancellation_reason = $request->cancellation_reason;
                }
                break;
        }

        $appointment->save();

        // Send status update notification if status changed
        if ($oldStatus !== $request->status) {
            $notificationService = app(NotificationService::class);
            try {
                $notificationService->sendBookingStatusUpdate($appointment, $oldStatus);
            } catch (\Exception $e) {
                \Log::error('Failed to send status update email: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Appointment status updated successfully',
            'data' => $appointment->load(['user', 'service', 'staff'])
        ]);
    }

    /**
     * Assign staff to appointment
     */
    public function assignStaff(Request $request, Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        // Only admins, managers, owners, and receptionists can assign staff
        if (!$user->hasRole(['Admin', 'Owner', 'Manager', 'Receptionist'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to assign staff'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|exists:users,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Verify the staff member belongs to the same tenant
        $staff = User::find($request->staff_id);
        if ($staff->tenant_id !== $user->tenant_id) {
            return response()->json([
                'success' => false,
                'message' => 'Staff member not found'
            ], 404);
        }

        $appointment->staff_id = $request->staff_id;
        $appointment->save();

        return response()->json([
            'success' => true,
            'message' => 'Staff assigned successfully',
            'data' => $appointment->load(['user', 'service', 'staff'])
        ]);
    }

    /**
     * Get available staff for admin assignment (internal use)
     * @return JsonResponse
     */
    public function getStaffForAssignment(): JsonResponse
    {
        $user = Auth::user();

        $staff = User::where('tenant_id', $user->tenant_id)
            ->whereHas('roles', function ($query) {
                $query->whereIn('name', ['Staff', 'Manager', 'Owner']);
            })
            ->select('id', 'name', 'email')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $staff
        ]);
    }

    /**
     * Get today's schedule
     */
    public function todaySchedule(): JsonResponse
    {
        $user = Auth::user();
        $today = Carbon::today();

        $query = Appointment::with(['user', 'service', 'staff'])
            ->where('tenant_id', $user->tenant_id)
            ->whereDate('appointment_date', $today);

        if ($user->hasRole(['Staff', 'Receptionist']) && !$user->hasRole(['Admin', 'Owner', 'Manager'])) {
            $query->where('staff_id', $user->id);
        } else {
            $query->whereIn('status', ['pending', 'confirmed']);
        }

        $appointments = $query->orderBy('appointment_time', 'asc')->get();

        return response()->json([
            'success' => true,
            'appointments' => $appointments
        ]);
    }

    /**
     * Add notes to appointment
     */
    public function addNotes(Request $request, Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        // Check if user can add notes to this appointment
        if (!$user->hasRole(['Admin', 'Owner', 'Manager']) &&
            $appointment->staff_id !== $user->id &&
            !$user->hasRole('Receptionist')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this appointment'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'notes' => 'required|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $appointment->notes = $request->notes;
        $appointment->save();

        return response()->json([
            'success' => true,
            'message' => 'Notes updated successfully',
            'data' => $appointment->load(['user', 'service', 'staff'])
        ]);
    }

    /**
     * @param Request $request
     * @return ResponseFactory|Application|JsonResponse|Response
     */
    public function customerBooking(Request $request): Application|Response|JsonResponse|ResponseFactory
    {
        $user = Auth::user();

         if (!$user->hasRole('Customer') && !$user->hasAnyRole(['Customer', 'Admin', 'Owner', 'Manager'])) {
             return $this->jsonServerError('Only customers can make bookings through this endpoint');
         }

        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id',
            'tenant_id' => 'required|exists:tenants,id',
            'appointment_date' => 'required|date|after_or_equal:today',
            'appointment_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string|max:500',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'staff_id' => 'nullable|exists:users,id'
        ]);

        if ($validator->fails()) {
            return $this->jsonServerError('Validation failed');
        }

        $service = Service::where('id', $request->service_id)
            ->where('tenant_id', $request->tenant_id)
            ->where('is_active', true)
            ->first();

        if (!$service) {
            return $this->jsonServerError( 'Service not found or not available');
        }

        // STRONG VALIDATION: Check for booking conflicts
        $appointmentDate = Carbon::parse($request->appointment_date);
        $appointmentTime = $request->appointment_time;
        $requestedStart = Carbon::parse($appointmentDate->format('Y-m-d') . ' ' . $appointmentTime);
        $requestedEnd = $requestedStart->copy()->addMinutes($service->duration_minutes);

        // Check if the requested time is in the past
        if ($requestedStart->lte(Carbon::now())) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot book appointments in the past'
            ], 400);
        }

        // Build conflict check query
        $conflictQuery = Appointment::where('tenant_id', $request->tenant_id)
            ->whereDate('appointment_date', $appointmentDate)
            ->whereIn('status', ['pending', 'confirmed']);

        // If staff is specified, check their availability
        if ($request->staff_id) {
            $conflictQuery->where('staff_id', $request->staff_id);
        }

        $existingAppointments = $conflictQuery->get();

        // Check for time slot conflicts
        foreach ($existingAppointments as $existing) {
            $existingDate = Carbon::parse($existing->appointment_date);
            $existingStart = Carbon::parse($existingDate->format('Y-m-d') . ' ' . $existing->appointment_time);
            $existingEnd = $existingStart->copy()->addMinutes($existing->duration_minutes);

            // Check if appointments overlap
            if ($requestedStart->lt($existingEnd) && $requestedEnd->gt($existingStart)) {
                $staffMessage = $request->staff_id
                    ? 'The selected staff member is not available at this time.'
                    : 'This time slot is already booked.';

                return response()->json([
                    'success' => false,
                    'message' => $staffMessage . ' Please choose a different time or date.',
                    'conflict' => true,
                    'conflicting_appointment' => [
                        'time' => $existing->appointment_time,
                        'service' => $existing->service_name,
                        'duration' => $existing->duration_minutes
                    ]
                ], 409); // 409 Conflict status code
            }
        }

        // Auto-create client record when customer books appointment
        \Log::info('Creating client for booking', [
            'user_email' => $user->email,
            'tenant_id' => $service->tenant_id,
            'user_name' => $user->name
        ]);
        
        $client = Client::firstOrCreate(
            [
                'email' => $user->email,
                'tenant_id' => $service->tenant_id
            ],
            [
                'name' => $user->name,
                'phone' => $user->phone,
                'date_of_birth' => null,
                'address' => null,
                'notes' => 'Auto-created from customer booking',
                'is_active' => true
            ]
        );
        
        \Log::info('Client created/found', [
            'client_id' => $client->id,
            'was_recently_created' => $client->wasRecentlyCreated
        ]);

        // Get payment method
        $paymentMethod = \App\Models\PaymentMethod::find($request->payment_method_id);
        $totalAmount = $service->price;

        // Calculate fees if applicable
        if ($paymentMethod) {
            $totalAmount = $paymentMethod->getTotalAmountWithFees($service->price);
        }

        $appointment = Appointment::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'tenant_id' => $service->tenant_id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'staff_id' => $request->staff_id, // Optional - can be null
            'appointment_date' => $request->appointment_date,
            'appointment_time' => $request->appointment_time,
            'duration_minutes' => $service->duration_minutes,
            'price' => $service->price,
            'status' => 'pending',
            'phone' => $user->phone,
            'total_amount' => $service->price,
            'total_price' => $totalAmount,
            'notes' => $request->notes,
            'is_guest_booking' => false,
            'booking_reference' => 'CUST-' . strtoupper(substr(uniqid(), -6)),
            'payment_method' => $paymentMethod->name,
            'payment_status' => 'pending'
        ]);
        
        \Log::info('Appointment created with client', [
            'appointment_id' => $appointment->id,
            'client_id' => $appointment->client_id,
            'booking_reference' => $appointment->booking_reference
        ]);

        // Process payment based on payment method type
        if ($paymentMethod->type === 'wallet') {
            // Pay from wallet
            $wallet = \App\Models\Wallet::firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'currency' => 'ZAR', 'is_active' => true]
            );

            if ($wallet->hasBalance($totalAmount)) {
                try {
                    $wallet->debit(
                        $totalAmount,
                        "Payment for {$service->name} appointment",
                        $appointment->id,
                        $paymentMethod->id
                    );
                    $appointment->update([
                        'payment_status' => 'paid'
                        // Status remains 'pending' - staff must confirm
                    ]);
                } catch (\Exception $e) {
                    return $this->jsonServerError('Insufficient wallet balance');
                }
            } else {
                return $this->jsonServerError('Insufficient wallet balance. Please add funds to your wallet.');
            }
        } else {
            // For other payment methods, mark as pending payment
            // Payment will be completed at the salon or via external gateway
            // Status remains 'pending' - staff must confirm
            $appointment->update([
                'payment_status' => 'pending'
            ]);
        }

        // Send notifications
        $notificationService = app(NotificationService::class);

        // Send booking confirmation to customer
        try {
            $notificationService->sendBookingConfirmation($appointment);
        } catch (\Exception $e) {
            \Log::error('Failed to send customer booking confirmation email: ' . $e->getMessage());
        }

        // Notify staff of new booking
        try {
            $notificationService->notifyStaffNewBooking($appointment);
        } catch (\Exception $e) {
            \Log::error('Failed to send staff notification email: ' . $e->getMessage());
        }

        // Load relationships for response
        $appointment->load(['service', 'tenant', 'staff']);

        return response()->json([
            'success' => true,
            'message' => 'Appointment booked successfully',
            'appointment' => $appointment
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function customerBookings(Request $request): JsonResponse
    {
        $user = Auth::user();

        $query = Appointment::with(['service', 'staff', 'tenant'])
            ->where('user_id', $user->id);

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('date_from')) {
            $query->whereDate('appointment_date', '>=', $request->date_from);
        }
        if ($request->has('date_to')) {
            $query->whereDate('appointment_date', '<=', $request->date_to);
        }

        $appointments = $query->orderBy('appointment_date', 'desc')
            ->orderBy('appointment_time', 'desc')
            ->get();

        $appointmentsData = $appointments->map(function ($appointment) {
            try {
                // Parse appointment date and time
                $appointmentDate = Carbon::parse($appointment->appointment_date);
                $timeString = $appointment->appointment_time;

                // Combine date and time
                if (strlen($timeString) > 5) {
                    $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i:s', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
                } else {
                    $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
                }

                $now = Carbon::now();

                // Check if appointment is in the future and at least 24 hours away
                $hoursUntilAppointment = $now->diffInHours($appointmentDateTime, false);
                $canModify = !in_array($appointment->status, ['cancelled', 'completed']) &&
                            $appointmentDateTime->isFuture() &&
                            $hoursUntilAppointment >= 24;
            } catch (\Exception $e) {
                \Log::error('Error calculating can_modify: ' . $e->getMessage());
                $canModify = false;
            }

            $reviewStats = [
                'average_rating' => null,
                'total_reviews' => 0
            ];

            if ($appointment->service) {
                $stats = Review::where('service_id', $appointment->service->id)
                    ->where('is_approved', true)
                    ->selectRaw('AVG(overall_rating) as avg_rating, COUNT(*) as total_reviews')
                    ->first();

                $reviewStats = [
                    'average_rating' => $stats->avg_rating ? round($stats->avg_rating, 1) : null,
                    'total_reviews' => $stats->total_reviews ?? 0
                ];
            }

            return [
                'id' => $appointment->id,
                'booking_reference' => $appointment->booking_reference,
                'service' => $appointment->service ? [
                    'id' => $appointment->service->id,
                    'name' => $appointment->service->name,
                    'price' => $appointment->service->price,
                    'duration_minutes' => $appointment->service->duration_minutes,
                    'category' => $appointment->service->category,
                    'description' => $appointment->service->description,
                    'image_url' => $appointment->service->image_url,
                    'is_on_promotion' => $appointment->service->is_on_promotion ?? false,
                    'has_promotion' => $appointment->service->is_currently_on_promotion ?? false,
                    'is_currently_on_promotion' => $appointment->service->is_currently_on_promotion ?? false,
                    'promotion_price' => $appointment->service->promotion_price,
                    'promotion_discount_percentage' => $appointment->service->promotion_discount_percentage,
                    'promotion_title' => $appointment->service->promotion_title,
                    'promotion_description' => $appointment->service->promotion_description,
                    'promotion_start_date' => $appointment->service->promotion_start_date,
                    'promotion_end_date' => $appointment->service->promotion_end_date,
                    'effective_price' => $appointment->service->is_currently_on_promotion
                        ? $appointment->service->promotion_price
                        : $appointment->service->price,
                    'average_rating' => $reviewStats['average_rating'],
                    'total_reviews' => $reviewStats['total_reviews'],
                ] : null,
                'service_name' => $appointment->service_name,
                'service_id' => $appointment->service_id,
                'tenant' => $appointment->tenant ? [
                    'id' => $appointment->tenant->id,
                    'name' => $appointment->tenant->name,
                    'address' => $appointment->tenant->address,
                    'phone' => $appointment->tenant->phone,
                    'email' => $appointment->tenant->email,
                ] : null,
                'staff' => $appointment->staff ? [
                    'id' => $appointment->staff->id,
                    'name' => $appointment->staff->name,
                    'specialization' => $appointment->staff->specialization,
                ] : null,
                'appointment_date' => $appointment->appointment_date,
                'appointment_time' => $appointment->appointment_time,
                'duration_minutes' => $appointment->duration_minutes,
                'price' => $appointment->price,
                'total_price' => $appointment->total_price,
                'status' => $appointment->status,
                'payment_method' => $appointment->payment_method,
                'payment_status' => $appointment->payment_status,
                'notes' => $appointment->notes,
                'confirmed_at' => $appointment->confirmed_at,
                'cancelled_at' => $appointment->cancelled_at,
                'cancellation_reason' => $appointment->cancellation_reason,
                'created_at' => $appointment->created_at,
                'can_cancel' => $canModify,
                'can_reschedule' => $canModify,
            ];
        });

        return response()->json($appointmentsData);
    }

    /**
     * @param Appointment $appointment
     * @return JsonResponse
     */
    public function customerBookingDetails(Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        if ($appointment->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Appointment not found'
            ], 404);
        }

        $appointment->load(['service', 'staff', 'user', 'tenant']);

        return response()->json([
            'success' => true,
            'appointment' => $appointment
        ]);
    }

    /**
     * @param Request $request
     * @param Appointment $appointment
     * @return ResponseFactory|Application|JsonResponse|Response
     */
    public function customerCancelBooking(Request $request, Appointment $appointment): Application|Response|JsonResponse|ResponseFactory
    {
        $user = Auth::user();

        if ($appointment->user_id !== $user->id) {
            return $this->jsonServerError( 'Appointment not found');
        }

        if (in_array($appointment->status, ['cancelled', 'completed'])) {
            return $this->jsonServerError('This appointment cannot be cancelled');
        }
        try {
            // Parse appointment date and time
            $appointmentDate = Carbon::parse($appointment->appointment_date);
            $timeString = $appointment->appointment_time;

            // Combine date and time
            if (strlen($timeString) > 5) {
                $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i:s', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
            } else {
                $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid appointment date/time format'
            ], 400);
        }

        $now = Carbon::now();
        $hoursUntilAppointment = $now->diffInHours($appointmentDateTime, false);

        if ($hoursUntilAppointment < 24) {
            return response()->json([
                'success' => false,
                'message' => 'Appointments can only be cancelled with at least 24 hours notice'
            ], 400);
        }

        $validator = Validator::make($request->all(), [
            'cancellation_reason' => 'nullable|string|max:500'
        ]);

        if ($validator->fails()) {
            return $this->jsonServerError('Validation failed');
        }

        $appointment->status = 'cancelled';
        $appointment->cancelled_at = now();
        $appointment->cancellation_reason = $request->cancellation_reason ?? 'Cancelled by customer';
        $appointment->save();

        // Process refund if payment was made via wallet
        if ($appointment->payment_status === 'paid' && $appointment->payment_method === 'Wallet') {
            $wallet = \App\Models\Wallet::where('user_id', $user->id)->first();
            if ($wallet) {
                try {
                    $refundAmount = $appointment->total_price ?? $appointment->price;
                    $wallet->credit(
                        $refundAmount,
                        "Refund for cancelled appointment: {$appointment->service_name}",
                        $appointment->id,
                        null
                    );
                    $appointment->payment_status = 'refunded';
                    $appointment->save();
                } catch (\Exception $e) {
                    \Log::error('Refund failed: ' . $e->getMessage());
                }
            }
        }

        // Send cancellation email
        try {
            $notificationService = app(\App\Services\NotificationService::class);
            // TODO: Create cancellation email method
        } catch (\Exception $e) {
            \Log::error('Failed to send cancellation email: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Appointment cancelled successfully',
            'refunded' => $appointment->payment_status === 'refunded'
        ]);
    }

    /**
     * Reschedule an appointment
     */
    public function rescheduleAppointment(Request $request, Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        if ($appointment->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Appointment not found'
            ], 404);
        }

        if (in_array($appointment->status, ['cancelled', 'completed'])) {
            return response()->json([
                'success' => false,
                'message' => 'This appointment cannot be rescheduled'
            ], 400);
        }

        $validator = Validator::make($request->all(), [
            'appointment_date' => 'required|date|after_or_equal:today',
            'appointment_time' => 'required|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Check if rescheduling is within 24 hours
        try {
            // Parse appointment date and time
            $appointmentDate = Carbon::parse($appointment->appointment_date);
            $timeString = $appointment->appointment_time;

            // Combine date and time
            if (strlen($timeString) > 5) {
                $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i:s', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
            } else {
                $appointmentDateTime = Carbon::createFromFormat('Y-m-d H:i', $appointmentDate->format('Y-m-d') . ' ' . $timeString);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid appointment time format'
            ], 400);
        }

        $now = Carbon::now();
        $hoursUntilAppointment = $now->diffInHours($appointmentDateTime, false);

        if ($hoursUntilAppointment < 24) {
            return response()->json([
                'success' => false,
                'message' => 'Appointments can only be rescheduled with at least 24 hours notice'
            ], 400);
        }

        // Store old details for notification
        $oldDate = $appointment->appointment_date;
        $oldTime = $appointment->appointment_time;

        // Update appointment
        $appointment->appointment_date = $request->appointment_date;
        $appointment->appointment_time = $request->appointment_time;
        $appointment->save();

        // Send rescheduling notification
        try {
            $notificationService = app(\App\Services\NotificationService::class);
            // TODO: Create rescheduling email method
        } catch (\Exception $e) {
            \Log::error('Failed to send rescheduling email: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Appointment rescheduled successfully',
            'appointment' => $appointment->load(['service', 'tenant', 'staff'])
        ]);
    }

    /**
     * Modify appointment (change service)
     */
    public function modifyAppointment(Request $request, Appointment $appointment): JsonResponse
    {
        $user = Auth::user();

        if ($appointment->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Appointment not found'
            ], 404);
        }

        if (in_array($appointment->status, ['cancelled', 'completed'])) {
            return response()->json([
                'success' => false,
                'message' => 'This appointment cannot be modified'
            ], 400);
        }

        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Get new service
        $service = \App\Models\Service::find($request->service_id);

        if (!$service || !$service->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Service not available'
            ], 400);
        }

        // Calculate price difference
        $oldPrice = $appointment->total_price ?? $appointment->price;
        $newPrice = $service->price;
        $priceDifference = $newPrice - $oldPrice;

        // If new service is more expensive and paid via wallet, charge difference
        if ($priceDifference > 0 && $appointment->payment_status === 'paid' && $appointment->payment_method === 'Wallet') {
            $wallet = \App\Models\Wallet::where('user_id', $user->id)->first();
            if ($wallet) {
                if (!$wallet->hasBalance($priceDifference)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Insufficient wallet balance for service upgrade'
                    ], 400);
                }

                try {
                    $wallet->debit(
                        $priceDifference,
                        "Additional charge for service change: {$service->name}",
                        $appointment->id,
                        null
                    );
                } catch (\Exception $e) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to process payment'
                    ], 500);
                }
            }
        }

        // If new service is cheaper and paid via wallet, refund difference
        if ($priceDifference < 0 && $appointment->payment_status === 'paid' && $appointment->payment_method === 'Wallet') {
            $wallet = \App\Models\Wallet::where('user_id', $user->id)->first();
            if ($wallet) {
                try {
                    $wallet->credit(
                        abs($priceDifference),
                        "Refund for service change: {$service->name}",
                        $appointment->id,
                        null
                    );
                } catch (\Exception $e) {
                    \Log::error('Refund failed: ' . $e->getMessage());
                }
            }
        }

        // Update appointment
        $appointment->service_id = $service->id;
        $appointment->service_name = $service->name;
        $appointment->price = $service->price;
        $appointment->total_price = $service->price;
        $appointment->duration_minutes = $service->duration_minutes;
        $appointment->save();

        return response()->json([
            'success' => true,
            'message' => 'Appointment modified successfully',
            'price_difference' => $priceDifference,
            'appointment' => $appointment->load(['service', 'tenant', 'staff'])
        ]);
    }

    /**
     * Get cancellation policy
     */
    public function getCancellationPolicy(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'policy' => [
                'cancellation_window' => 24, // hours
                'refund_eligible' => ['Wallet'],
                'non_refundable' => ['Cash', 'Credit/Debit Card', 'Bank Transfer (EFT)', 'Mobile Payment'],
                'policy_text' => 'Appointments can be cancelled with at least 24 hours notice. Refunds are only available for payments made via Wallet. Other payment methods are non-refundable.',
                'reschedule_window' => 24, // hours
                'reschedule_policy' => 'Appointments can be rescheduled with at least 24 hours notice at no additional charge.'
            ]
        ]);
    }

    /**
     * Get available staff for customer booking (public/customer use)
     */
    public function getAvailableStaffForBooking(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id',
            'tenant_id' => 'required|exists:tenants,id',
            'appointment_date' => 'nullable|date',
            'appointment_time' => 'nullable|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $service = \App\Models\Service::find($request->service_id);

        // Get all staff from the tenant who can perform this service
        $staff = \App\Models\User::where('tenant_id', $request->tenant_id)
            ->whereHas('roles', function($query) {
                $query->whereIn('name', ['Staff', 'Manager', 'Owner']);
            })
            ->where('is_active', true)
            ->get()
            ->map(function($user) use ($request) {
                // Check availability if date and time provided
                $isAvailable = true;
                if ($request->appointment_date && $request->appointment_time) {
                    $existingAppointment = \App\Models\Appointment::where('staff_id', $user->id)
                        ->where('appointment_date', $request->appointment_date)
                        ->where('appointment_time', $request->appointment_time)
                        ->whereNotIn('status', ['cancelled'])
                        ->exists();

                    $isAvailable = !$existingAppointment;
                }

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'specialization' => $user->specialization,
                    'hire_date' => $user->hire_date,
                    'is_available' => $isAvailable,
                    'avatar' => $user->avatar ?? null,
                    // Calculate rating from completed appointments
                    'rating' => 4.5, // TODO: Calculate from reviews
                    'total_appointments' => \App\Models\Appointment::where('staff_id', $user->id)
                        ->where('status', 'completed')
                        ->count(),
                ];
            });

        return response()->json([
            'success' => true,
            'staff' => $staff,
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
            ]
        ]);
    }

    /**
     * Get available time slots for booking with conflict checking
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id',
            'tenant_id' => 'required|exists:tenants,id',
            'date' => 'required|date|after_or_equal:today',
            'staff_id' => 'nullable|exists:users,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $service = Service::where('id', $request->service_id)
            ->where('tenant_id', $request->tenant_id)
            ->where('is_active', true)
            ->first();

        if (!$service) {
            return response()->json([
                'success' => false,
                'message' => 'Service not found'
            ], 404);
        }

        $date = Carbon::parse($request->date);
        $staffId = $request->staff_id;

        // Get existing appointments for this date
        $query = Appointment::where('tenant_id', $request->tenant_id)
            ->whereDate('appointment_date', $date)
            ->whereIn('status', ['pending', 'confirmed']);

        // If specific staff is selected, only check their availability
        if ($staffId) {
            $query->where('staff_id', $staffId);
        }

        $existingAppointments = $query->get();

        // Generate available slots (9 AM to 6 PM, every 30 minutes)
        $availableSlots = [];
        $startTime = Carbon::parse($date->format('Y-m-d') . ' 09:00:00');
        $endTime = Carbon::parse($date->format('Y-m-d') . ' 18:00:00');

        while ($startTime->lt($endTime)) {
            $timeSlot = $startTime->format('H:i');
            $slotDateTime = Carbon::parse($date->format('Y-m-d') . ' ' . $timeSlot);

            // Check if slot is available
            $isAvailable = true;

            // Check if it's not in the past (for today's date)
            if ($date->isToday() && $slotDateTime->lte(Carbon::now())) {
                $isAvailable = false;
            }

            // Check for conflicts with existing appointments
            if ($isAvailable) {
                foreach ($existingAppointments as $existing) {
                    // Parse the existing appointment date properly
                    $existingDate = Carbon::parse($existing->appointment_date);
                    $existingStart = Carbon::parse($existingDate->format('Y-m-d') . ' ' . $existing->appointment_time);
                    $existingEnd = $existingStart->copy()->addMinutes($existing->duration_minutes);
                    $slotEnd = $slotDateTime->copy()->addMinutes($service->duration_minutes);

                    // Check if slots overlap
                    if ($slotDateTime->lt($existingEnd) && $slotEnd->gt($existingStart)) {
                        $isAvailable = false;
                        break;
                    }
                }
            }

            if ($isAvailable) {
                $availableSlots[] = [
                    'time' => $timeSlot,
                    'available' => true,
                    'label' => $startTime->format('g:i A')
                ];
            }

            $startTime->addMinutes(30);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'date' => $date->format('Y-m-d'),
                'service' => $service->name,
                'available_slots' => $availableSlots
            ]
        ]);
    }

    /**
     * Get customer appointment history
     */
    public function customerHistory(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $appointments = Appointment::where('user_id', $user->id)
                ->with(['service', 'staff', 'tenant'])
                ->orderBy('appointment_date', 'desc')
                ->orderBy('appointment_time', 'desc')
                ->get()
                ->map(function ($appointment) {
                    return [
                        'id' => $appointment->id,
                        'service_name' => $appointment->service->name ?? $appointment->service_name,
                        'service_category' => $appointment->service->category ?? 'N/A',
                        'tenant_name' => $appointment->tenant->name ?? 'N/A',
                        'staff_name' => $appointment->staff->name ?? 'Not assigned',
                        'appointment_date' => $appointment->appointment_date->format('Y-m-d'),
                        'appointment_time' => $appointment->appointment_time,
                        'status' => $appointment->status,
                        'total_price' => $appointment->total_price,
                        'payment_method' => $appointment->payment_method ?? 'Not specified',
                        'payment_status' => $appointment->payment_status ?? 'pending',
                        'created_at' => $appointment->created_at->toISOString(),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => [
                    'appointments' => $appointments
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch appointment history',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }
}
