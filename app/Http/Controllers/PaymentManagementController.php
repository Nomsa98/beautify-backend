<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentManagementController extends Controller
{
    /**
     * Get payments list with stats
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        // Get payments for this tenant through appointments
        $query = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->with(['appointment.service', 'appointment.user', 'appointment.client', 'user']);

        // Filter by status
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter by payment method
        if ($request->has('payment_method') && $request->payment_method !== 'all') {
            $query->where('payment_method', $request->payment_method);
        }

        // Filter by date range
        if ($request->has('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->has('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Search by transaction reference or user
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_reference', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($q) use ($search) {
                      $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        $payments = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'payments' => $payments,
            'stats' => $this->getPaymentStats($tenantId)
        ]);
    }

    /**
     * Get payment statistics
     */
    private function getPaymentStats($tenantId): array
    {
        $today = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek();
        
        // Today's revenue
        $todayRevenue = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'completed')
            ->whereDate('created_at', $today)
            ->sum('amount');

        // This week's revenue
        $weekRevenue = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'completed')
            ->where('created_at', '>=', $weekStart)
            ->sum('amount');

        // Pending payments
        $pendingAmount = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'pending')
            ->sum('amount');

        // Refunds
        $refundsAmount = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'refunded')
            ->sum('amount');

        // Payment method breakdown
        $paymentMethods = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->get();

        return [
            'today_revenue' => $todayRevenue,
            'week_revenue' => $weekRevenue,
            'pending_amount' => $pendingAmount,
            'refunds_amount' => $refundsAmount,
            'payment_methods' => $paymentMethods,
            'total_transactions' => Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->count()
        ];
    }

    /**
     * Mark cash payment as paid
     */
    public function markAsPaid(Request $request, $paymentId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        
        // Verify tenant ownership
        if ($payment->appointment->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $payment->markAsCompleted();
        
        // Also update appointment payment status
        $payment->appointment->update(['payment_status' => 'paid']);

        return response()->json([
            'message' => 'Payment marked as completed',
            'payment' => $payment->fresh()
        ]);
    }

    /**
     * Process refund
     */
    public function refund(Request $request, $paymentId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        
        // Verify tenant ownership
        if ($payment->appointment->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($payment->status !== 'completed') {
            return response()->json(['message' => 'Can only refund completed payments'], 400);
        }

        $payment->markAsRefunded();
        
        // Update appointment status
        $payment->appointment->update([
            'payment_status' => 'refunded',
            'status' => 'cancelled'
        ]);

        // If payment was made via wallet, refund to wallet
        if ($payment->payment_method === 'wallet') {
            $wallet = \App\Models\Wallet::where('user_id', $payment->user_id)->first();
            if ($wallet) {
                $wallet->credit(
                    $payment->amount,
                    "Refund for {$payment->appointment->service_name}",
                    $payment->appointment_id,
                    null
                );
            }
        }

        return response()->json([
            'message' => 'Payment refunded successfully',
            'payment' => $payment->fresh()
        ]);
    }

    /**
     * Export payments data
     */
    public function export(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $payments = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->with(['appointment.service', 'appointment.user', 'appointment.client', 'user'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($payment) {
                return [
                    'reference' => $payment->transaction_reference ?? $payment->appointment->booking_reference,
                    'customer_name' => $payment->appointment->client->name ?? $payment->user->name,
                    'customer_email' => $payment->user->email,
                    'service' => $payment->appointment->service->name,
                    'amount' => $payment->amount,
                    'payment_method' => $payment->payment_method,
                    'status' => $payment->status,
                    'date' => $payment->created_at->format('Y-m-d H:i:s'),
                    'paid_at' => $payment->paid_at?->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'payments' => $payments,
            'exported_at' => now(),
            'total_records' => $payments->count()
        ]);
    }

    /**
     * Get payment details
     */
    public function show(Request $request, $paymentId): JsonResponse
    {
        $payment = Payment::with(['appointment.service', 'appointment.user', 'appointment.client', 'user'])
            ->findOrFail($paymentId);
        
        // Verify tenant ownership
        if ($payment->appointment->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'payment' => $payment
        ]);
    }

    /**
     * Get payment analytics
     */
    public function analytics(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());

        // Revenue by payment method
        $revenueByMethod = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->get();

        // Daily revenue trend
        $dailyRevenue = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, SUM(amount) as revenue, COUNT(*) as transactions')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Success rate
        $totalPayments = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $successfulPayments = Payment::whereHas('appointment', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $successRate = $totalPayments > 0 ? ($successfulPayments / $totalPayments) * 100 : 0;

        return response()->json([
            'revenue_by_method' => $revenueByMethod,
            'daily_revenue' => $dailyRevenue,
            'success_rate' => round($successRate, 2),
            'total_payments' => $totalPayments,
            'successful_payments' => $successfulPayments
        ]);
    }
}
