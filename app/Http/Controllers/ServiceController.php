<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ServiceController extends Controller
{
    /**
     * Display a listing of services
     */
    public function index(Request $request): JsonResponse
    {
        $query = Service::with('tenant');

        // Filter by tenant if user is not admin
        if (!$request->user()->hasRole(['Admin', 'Super Admin'])) {
            $query->where('tenant_id', $request->user()->tenant_id);
        }

        // Filter by category if provided
        if ($request->has('category')) {
            $query->where('category', $request->category);
        }

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $services = $query->orderBy('category')->orderBy('name')->get()
            ->map(function($service) {
                // Add review statistics
                $reviewStats = \App\Models\Review::where('service_id', $service->id)
                    ->where('is_approved', true)
                    ->selectRaw('AVG(overall_rating) as avg_rating, COUNT(*) as total_reviews')
                    ->first();
                
                // Convert to array and add rating data
                $serviceArray = $service->toArray();
                $serviceArray['average_rating'] = $reviewStats->avg_rating ? round($reviewStats->avg_rating, 1) : null;
                $serviceArray['total_reviews'] = $reviewStats->total_reviews ?? 0;
                
                return $serviceArray;
            })
            ->values(); // Convert collection to array with sequential keys

        return response()->json([
            'services' => $services
        ]);
    }

    /**
     * Store a newly created service
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'price' => 'required|numeric|min:0|max:999999.99',
            'duration_minutes' => 'required|integer|min:15|max:480',
            'category' => 'required|string|max:100',
            'is_active' => 'required|in:0,1,true,false',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'staff_required' => 'required|in:0,1,true,false',
            'booking_buffer_minutes' => 'integer|min:0|max:120'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();
        $data['tenant_id'] = $request->user()->tenant_id;
        
        // Convert string boolean values to actual booleans
        $data['is_active'] = in_array($data['is_active'], ['1', 'true', true], true);
        $data['staff_required'] = in_array($data['staff_required'], ['1', 'true', true], true);

        // Handle image upload
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('services', 'public');
            $data['image_url'] = Storage::url($imagePath);
        }

        $service = Service::create($data);

        return response()->json([
            'message' => 'Service created successfully',
            'service' => $service->load('tenant')
        ], 201);
    }

    /**
     * Display the specified service
     */
    public function show(Service $service): JsonResponse
    {
        $service->load('tenant');
        
        return response()->json([
            'service' => $service
        ]);
    }

    /**
     * Update the specified service
     */
    public function update(Request $request, Service $service): JsonResponse
    {
        // Check if user can update this service
        if (!$request->user()->hasRole(['Admin', 'Super Admin']) && 
            $service->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'price' => 'required|numeric|min:0|max:999999.99',
            'duration_minutes' => 'required|integer|min:15|max:480',
            'category' => 'required|string|max:100',
            'is_active' => 'required|in:0,1,true,false',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'staff_required' => 'required|in:0,1,true,false',
            'booking_buffer_minutes' => 'integer|min:0|max:120',
            // Promotion fields
            'is_on_promotion' => 'nullable|boolean',
            'promotion_title' => 'nullable|string|max:255',
            'promotion_description' => 'nullable|string|max:1000',
            'promotion_discount_percentage' => 'nullable|numeric|min:0|max:100',
            'promotion_price' => 'nullable|numeric|min:0|max:999999.99',
            'promotion_start_date' => 'nullable|date',
            'promotion_end_date' => 'nullable|date|after_or_equal:promotion_start_date'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();
        
        // Convert string boolean values to actual booleans
        $data['is_active'] = in_array($data['is_active'], ['1', 'true', true], true);
        $data['staff_required'] = in_array($data['staff_required'], ['1', 'true', true], true);

        // Handle image upload
        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($service->image_url) {
                $oldImagePath = str_replace('/storage/', '', $service->image_url);
                Storage::disk('public')->delete($oldImagePath);
            }
            
            $imagePath = $request->file('image')->store('services', 'public');
            $data['image_url'] = Storage::url($imagePath);
        }

        $service->update($data);

        return response()->json([
            'message' => 'Service updated successfully',
            'service' => $service->load('tenant')
        ]);
    }

    /**
     * Remove the specified service
     */
    public function destroy(Service $service): JsonResponse
    {
        // Delete associated image
        if ($service->image_url) {
            $imagePath = str_replace('/storage/', '', $service->image_url);
            Storage::disk('public')->delete($imagePath);
        }

        $service->delete();

        return response()->json([
            'message' => 'Service deleted successfully'
        ]);
    }

    /**
     * Get services for public viewing (guests/customers)
     */
    public function publicServices(Request $request): JsonResponse
    {
        $tenantId = $request->get('tenant_id');
        
        $query = Service::where('is_active', true)->with('tenant:id,name');
        
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $services = $query->orderBy('category')
                         ->orderBy('name')
                         ->get([
                             'id', 'name', 'description', 'price', 'duration_minutes', 'category', 'image_url', 'tenant_id',
                             'is_on_promotion', 'promotion_price', 'promotion_discount_percentage', 
                             'promotion_start_date', 'promotion_end_date', 'promotion_title', 'promotion_description'
                         ])
                         ->map(function($service) {
                             // Add review statistics
                             $reviewStats = \App\Models\Review::where('service_id', $service->id)
                                 ->where('is_approved', true)
                                 ->selectRaw('AVG(overall_rating) as avg_rating, COUNT(*) as total_reviews')
                                 ->first();
                             
                             $service->average_rating = $reviewStats->avg_rating ? round($reviewStats->avg_rating, 1) : null;
                             $service->total_reviews = $reviewStats->total_reviews ?? 0;
                             
                             return $service;
                         });

        return response()->json([
            'services' => $services
        ]);
    }

    /**
     * Get services for public viewing (alias for publicServices)
     */
    public function publicIndex(Request $request): JsonResponse
    {
        return $this->publicServices($request);
    }

    /**
     * Get service categories
     */
    public function categories(Request $request): JsonResponse
    {
        $query = Service::select('category')->distinct();

        if (!$request->user()->hasRole(['Admin', 'Super Admin'])) {
            $query->where('tenant_id', $request->user()->tenant_id);
        }

        $categories = $query->pluck('category');

        return response()->json([
            'categories' => $categories
        ]);
    }

    /**
     * Get service categories (alias for categories)
     */
    public function getCategories(Request $request): JsonResponse
    {
        return $this->categories($request);
    }
}
