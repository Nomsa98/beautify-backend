<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class ReviewController extends Controller
{
    /**
     * Submit a review for a completed appointment
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'appointment_id' => 'required|exists:appointments,id',
            'service_rating' => 'required|integer|min:1|max:5',
            'staff_rating' => 'nullable|integer|min:1|max:5',
            'overall_rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:100',
            'comment' => 'nullable|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Verify appointment belongs to user and is completed
        $appointment = Appointment::where('id', $request->appointment_id)
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->with('service') // Load service relationship
            ->first();

        if (!$appointment) {
            return response()->json([
                'success' => false,
                'message' => 'Appointment not found or not eligible for review'
            ], 404);
        }

        // Verify service exists
        if (!$appointment->service_id) {
            return response()->json([
                'success' => false,
                'message' => 'Service information not available for this appointment'
            ], 400);
        }

        // Check if review already exists
        $existingReview = Review::where('appointment_id', $appointment->id)->first();
        if ($existingReview) {
            return response()->json([
                'success' => false,
                'message' => 'You have already reviewed this appointment'
            ], 400);
        }

        // Create review
        $review = Review::create([
            'tenant_id' => $appointment->tenant_id,
            'user_id' => $user->id,
            'appointment_id' => $appointment->id,
            'service_id' => $appointment->service_id,
            'staff_id' => $appointment->staff_id ?? null,
            'service_rating' => $request->service_rating,
            'staff_rating' => $request->staff_rating,
            'overall_rating' => $request->overall_rating,
            'title' => $request->title,
            'comment' => $request->comment,
            'is_verified' => true, // Verified because they completed the appointment
            'is_approved' => true
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Review submitted successfully',
            'data' => $review->load(['user', 'service', 'staff'])
        ]);
    }

    /**
     * Get reviews for a service
     */
    public function getServiceReviews(Request $request, $serviceId): JsonResponse
    {
        $reviews = Review::where('service_id', $serviceId)
            ->approved()
            ->with(['user', 'staff'])
            ->orderBy('is_featured', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $stats = [
            'average_rating' => Review::where('service_id', $serviceId)
                ->approved()
                ->avg('overall_rating'),
            'total_reviews' => Review::where('service_id', $serviceId)
                ->approved()
                ->count(),
            'rating_distribution' => [
                5 => Review::where('service_id', $serviceId)->approved()->where('overall_rating', 5)->count(),
                4 => Review::where('service_id', $serviceId)->approved()->where('overall_rating', 4)->count(),
                3 => Review::where('service_id', $serviceId)->approved()->where('overall_rating', 3)->count(),
                2 => Review::where('service_id', $serviceId)->approved()->where('overall_rating', 2)->count(),
                1 => Review::where('service_id', $serviceId)->approved()->where('overall_rating', 1)->count(),
            ]
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'reviews' => $reviews->items(),
                'stats' => $stats,
                'pagination' => [
                    'current_page' => $reviews->currentPage(),
                    'total_pages' => $reviews->lastPage(),
                    'per_page' => $reviews->perPage(),
                    'total' => $reviews->total()
                ]
            ]
        ]);
    }

    /**
     * Get reviews for a staff member
     */
    public function getStaffReviews($staffId): JsonResponse
    {
        $reviews = Review::where('staff_id', $staffId)
            ->whereNotNull('staff_rating')
            ->approved()
            ->with(['user', 'service'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $stats = [
            'average_rating' => Review::where('staff_id', $staffId)
                ->whereNotNull('staff_rating')
                ->approved()
                ->avg('staff_rating'),
            'total_reviews' => Review::where('staff_id', $staffId)
                ->whereNotNull('staff_rating')
                ->approved()
                ->count()
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'reviews' => $reviews->items(),
                'stats' => $stats,
                'pagination' => [
                    'current_page' => $reviews->currentPage(),
                    'total_pages' => $reviews->lastPage(),
                    'per_page' => $reviews->perPage(),
                    'total' => $reviews->total()
                ]
            ]
        ]);
    }

    /**
     * Check if user can review an appointment
     */
    public function canReview($appointmentId): JsonResponse
    {
        $user = Auth::user();
        
        $appointment = Appointment::where('id', $appointmentId)
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->first();

        if (!$appointment) {
            return response()->json([
                'success' => false,
                'can_review' => false,
                'message' => 'Appointment not found or not completed'
            ]);
        }

        $existingReview = Review::where('appointment_id', $appointmentId)->first();

        return response()->json([
            'success' => true,
            'can_review' => !$existingReview,
            'has_review' => !!$existingReview,
            'review' => $existingReview
        ]);
    }

    /**
     * Admin: Get all reviews for monitoring
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();

        $query = Review::with(['user', 'service', 'staff', 'appointment'])
            ->where('tenant_id', $user->tenant_id);

        // Filters
        if ($request->has('status')) {
            if ($request->status === 'approved') {
                $query->where('is_approved', true);
            } elseif ($request->status === 'pending') {
                $query->where('is_approved', false);
            }
        }

        if ($request->has('rating')) {
            $query->where('overall_rating', $request->rating);
        }

        if ($request->has('service_id')) {
            $query->where('service_id', $request->service_id);
        }

        if ($request->has('staff_id')) {
            $query->where('staff_id', $request->staff_id);
        }

        $reviews = $query->orderBy('created_at', 'desc')->paginate(20);

        // Calculate statistics
        $stats = [
            'total_reviews' => Review::where('tenant_id', $user->tenant_id)->count(),
            'approved_reviews' => Review::where('tenant_id', $user->tenant_id)->where('is_approved', true)->count(),
            'pending_reviews' => Review::where('tenant_id', $user->tenant_id)->where('is_approved', false)->count(),
            'average_rating' => Review::where('tenant_id', $user->tenant_id)
                ->where('is_approved', true)
                ->avg('overall_rating'),
            'featured_reviews' => Review::where('tenant_id', $user->tenant_id)->where('is_featured', true)->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'reviews' => $reviews->items(),
                'stats' => $stats,
                'pagination' => [
                    'current_page' => $reviews->currentPage(),
                    'total_pages' => $reviews->lastPage(),
                    'per_page' => $reviews->perPage(),
                    'total' => $reviews->total()
                ]
            ]
        ]);
    }

    /**
     * Admin: Approve/reject review
     */
    public function updateStatus(Request $request, $reviewId): JsonResponse
    {
        $user = Auth::user();

        $review = Review::where('id', $reviewId)
            ->where('tenant_id', $user->tenant_id)
            ->first();

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Review not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'is_approved' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $review->update([
            'is_approved' => $request->is_approved
        ]);

        return response()->json([
            'success' => true,
            'message' => $request->is_approved ? 'Review approved' : 'Review rejected',
            'data' => $review
        ]);
    }

    /**
     * Admin: Toggle featured status
     */
    public function toggleFeatured($reviewId): JsonResponse
    {
        $user = Auth::user();

        $review = Review::where('id', $reviewId)
            ->where('tenant_id', $user->tenant_id)
            ->first();

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Review not found'
            ], 404);
        }

        $review->update([
            'is_featured' => !$review->is_featured
        ]);

        return response()->json([
            'success' => true,
            'message' => $review->is_featured ? 'Review featured' : 'Review unfeatured',
            'data' => $review
        ]);
    }

    /**
     * Admin: Delete review
     */
    public function destroy($reviewId): JsonResponse
    {
        $user = Auth::user();

        $review = Review::where('id', $reviewId)
            ->where('tenant_id', $user->tenant_id)
            ->first();

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Review not found'
            ], 404);
        }

        $review->delete();

        return response()->json([
            'success' => true,
            'message' => 'Review deleted successfully'
        ]);
    }
}

