<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class ProviderApprovalController extends Controller
{
    /**
     * Get all service providers with their approval status
     */
    public function index(Request $request): JsonResponse
    {
        // Only super admin can view all providers
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $query = Tenant::with(['owner', 'users']);

        // Filter by approval status
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('approval_status', $request->status);
        }

        // Search by name or email
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('business_license', 'like', "%{$search}%");
            });
        }

        $providers = $query->orderBy('created_at', 'desc')->paginate(20);

        // Get statistics
        $stats = [
            'total' => Tenant::count(),
            'pending' => Tenant::where('approval_status', 'pending')->count(),
            'approved' => Tenant::where('approval_status', 'approved')->count(),
            'rejected' => Tenant::where('approval_status', 'rejected')->count(),
            'suspended' => Tenant::where('approval_status', 'suspended')->count(),
        ];

        return response()->json([
            'providers' => $providers,
            'stats' => $stats
        ]);
    }

    /**
     * Get single provider details
     */
    public function show(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $tenant->load(['owner', 'users', 'services', 'appointments']);

        // Get provider statistics
        $stats = [
            'total_services' => $tenant->services()->count(),
            'active_services' => $tenant->services()->where('is_active', true)->count(),
            'total_appointments' => $tenant->appointments()->count(),
            'completed_appointments' => $tenant->appointments()->where('status', 'completed')->count(),
            'total_revenue' => $tenant->appointments()->where('status', 'completed')->sum('price'),
            'total_staff' => $tenant->users()->count(),
            'created_at' => $tenant->created_at,
        ];

        return response()->json([
            'provider' => $tenant,
            'stats' => $stats
        ]);
    }

    /**
     * Approve a service provider
     */
    public function approve(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($tenant->approval_status === 'approved') {
            return response()->json([
                'message' => 'Provider is already approved'
            ], 400);
        }

        $tenant->update([
            'approval_status' => 'approved',
            'license_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
            'rejection_reason' => null,
            'is_active' => true
        ]);

        // TODO: Send approval email notification to provider

        return response()->json([
            'message' => 'Provider approved successfully',
            'provider' => $tenant->fresh()
        ]);
    }

    /**
     * Reject a service provider
     */
    public function reject(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $tenant->update([
            'approval_status' => 'rejected',
            'rejection_reason' => $request->reason,
            'approved_at' => null,
            'approved_by' => null,
            'is_active' => false
        ]);

        // TODO: Send rejection email notification to provider

        return response()->json([
            'message' => 'Provider rejected',
            'provider' => $tenant->fresh()
        ]);
    }

    /**
     * Suspend a service provider
     */
    public function suspend(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $tenant->update([
            'approval_status' => 'suspended',
            'rejection_reason' => $request->reason,
            'is_active' => false
        ]);

        // TODO: Send suspension email notification to provider

        return response()->json([
            'message' => 'Provider suspended',
            'provider' => $tenant->fresh()
        ]);
    }

    /**
     * Reactivate a suspended/rejected provider
     */
    public function reactivate(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!in_array($tenant->approval_status, ['rejected', 'suspended'])) {
            return response()->json([
                'message' => 'Provider is not suspended or rejected'
            ], 400);
        }

        $tenant->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
            'rejection_reason' => null,
            'is_active' => true
        ]);

        // TODO: Send reactivation email notification to provider

        return response()->json([
            'message' => 'Provider reactivated successfully',
            'provider' => $tenant->fresh()
        ]);
    }

    /**
     * Update provider verification documents
     */
    public function updateDocuments(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$request->user()->hasRole('Super Admin') && $tenant->id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'business_description' => 'nullable|string|max:2000',
            'business_license' => 'nullable|string|max:255',
            'tax_id' => 'nullable|string|max:255',
            'verification_documents' => 'nullable|array'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $tenant->update($validator->validated());

        return response()->json([
            'message' => 'Documents updated successfully',
            'provider' => $tenant->fresh()
        ]);
    }
}
