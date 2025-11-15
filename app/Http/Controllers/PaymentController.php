<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Payment;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    protected $paystackService;

    public function __construct(PaystackService $paystackService)
    {
        $this->paystackService = $paystackService;
    }

    /**
     * Get Paystack public key
     */
    public function getPublicKey(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'public_key' => $this->paystackService->getPublicKey(),
        ]);
    }
    
    /**
     * Get available payment methods
     */
    public function getPaymentMethods(Request $request): JsonResponse
    {
        $query = \App\Models\PaymentMethod::query();
        
        // Filter active only
        if ($request->get('active_only', true)) {
            $query->where('is_active', true);
        }
        
        // Get global payment methods (tenant_id is null)
        $query->whereNull('tenant_id');
        
        $paymentMethods = $query->orderBy('sort_order')->get();
        
        return response()->json([
            'success' => true,
            'data' => $paymentMethods
        ]);
    }

    /**
     * Mark cash payment as completed (Staff only)
     */
    public function markCashPaymentCompleted(Request $request, $appointmentId): JsonResponse
    {
        $user = Auth::user();
        
        // Check if user is staff (case-insensitive check for various role names)
        $allowedRoles = ['staff', 'Staff', 'tenant_admin', 'Tenant Admin', 'admin', 'Admin', 'owner', 'Owner', 'manager', 'Manager'];
        $hasPermission = false;
        
        foreach ($allowedRoles as $role) {
            if ($user->hasRole($role)) {
                $hasPermission = true;
                break;
            }
        }
        
        if (!$hasPermission) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only staff can mark cash payments as completed.',
                'user_roles' => $user->roles->pluck('name') // Debug: show user's actual roles
            ], 403);
        }
        
        try {
            $appointment = Appointment::findOrFail($appointmentId);
            
            // Find the payment record
            $payment = Payment::where('appointment_id', $appointment->id)->first();
            
            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment record not found'
                ], 404);
            }
            
            // Only allow marking cash payments
            if ($payment->payment_method !== 'cash') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only cash payments can be manually marked as completed'
                ], 400);
            }
            
            // Update payment status
            $payment->update([
                'status' => 'completed',
                'paid_at' => now(),
                'payment_gateway_response' => array_merge(
                    $payment->payment_gateway_response ?? [],
                    [
                        'marked_by_staff' => $user->id,
                        'marked_by_name' => $user->name,
                        'marked_at' => now()->toDateTimeString()
                    ]
                )
            ]);
            
            // Update appointment payment status (use 'paid' not 'completed')
            $appointment->update([
                'payment_status' => 'paid'
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Payment marked as completed',
                'payment' => $payment,
                'appointment' => $appointment
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error marking cash payment as completed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to mark payment as completed: ' . $e->getMessage()
            ], 500);
        }
    }
}
