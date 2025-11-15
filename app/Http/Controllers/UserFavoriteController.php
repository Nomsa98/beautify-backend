<?php

namespace App\Http\Controllers;

use App\Models\UserFavorite;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class UserFavoriteController extends Controller
{
    /**
     * Get user's favorite services
     */
    public function index()
    {
        $user = Auth::user();
        
        $favorites = UserFavorite::where('user_id', $user->id)
            ->with(['service' => function($query) {
                $query->with('tenant:id,name,address');
            }])
            ->get();

        $favoriteServiceIds = $favorites->pluck('service_id')->toArray();
        
        return response()->json([
            'success' => true,
            'data' => [
                'favorite_service_ids' => $favoriteServiceIds,
                'favorites' => $favorites->map(function($favorite) {
                    return [
                        'id' => $favorite->id,
                        'service_id' => $favorite->service_id,
                        'service' => $favorite->service,
                        'created_at' => $favorite->created_at,
                    ];
                })
            ]
        ]);
    }

    /**
     * Add a service to favorites
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $serviceId = $request->service_id;

        // Check if already favorited
        $existingFavorite = UserFavorite::where('user_id', $user->id)
            ->where('service_id', $serviceId)
            ->first();

        if ($existingFavorite) {
            return response()->json([
                'success' => false,
                'message' => 'Service is already in favorites'
            ], 409);
        }

        $favorite = UserFavorite::create([
            'user_id' => $user->id,
            'service_id' => $serviceId
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Service added to favorites',
            'data' => $favorite
        ]);
    }

    /**
     * Remove a service from favorites
     */
    public function destroy($serviceId)
    {
        $user = Auth::user();

        $favorite = UserFavorite::where('user_id', $user->id)
            ->where('service_id', $serviceId)
            ->first();

        if (!$favorite) {
            return response()->json([
                'success' => false,
                'message' => 'Service not found in favorites'
            ], 404);
        }

        $favorite->delete();

        return response()->json([
            'success' => true,
            'message' => 'Service removed from favorites'
        ]);
    }

    /**
     * Toggle favorite status for a service
     */
    public function toggle(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'service_id' => 'required|exists:services,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $serviceId = $request->service_id;

        $favorite = UserFavorite::where('user_id', $user->id)
            ->where('service_id', $serviceId)
            ->first();

        if ($favorite) {
            // Remove from favorites
            $favorite->delete();
            return response()->json([
                'success' => true,
                'message' => 'Service removed from favorites',
                'is_favorite' => false
            ]);
        } else {
            // Add to favorites
            $favorite = UserFavorite::create([
                'user_id' => $user->id,
                'service_id' => $serviceId
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Service added to favorites',
                'is_favorite' => true,
                'data' => $favorite
            ]);
        }
    }

    /**
     * Sync favorites from localStorage to database
     */
    public function sync(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'service_ids' => 'required|array',
            'service_ids.*' => 'exists:services,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $serviceIds = $request->service_ids;

        // Clear existing favorites
        UserFavorite::where('user_id', $user->id)->delete();

        // Add new favorites
        $favorites = [];
        foreach ($serviceIds as $serviceId) {
            $favorites[] = [
                'user_id' => $user->id,
                'service_id' => $serviceId,
                'created_at' => now(),
                'updated_at' => now()
            ];
        }

        if (!empty($favorites)) {
            UserFavorite::insert($favorites);
        }

        return response()->json([
            'success' => true,
            'message' => 'Favorites synced successfully',
            'count' => count($favorites)
        ]);
    }
}
