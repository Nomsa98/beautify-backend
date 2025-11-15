<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\Tenant;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    /**
     * Global search for services with advanced filtering
     */
    public function searchServices(Request $request): JsonResponse
    {
        try {
            $query = $request->get('query', '');
            $category = $request->get('category');
            $tenantId = $request->get('tenant_id');
            $minPrice = $request->get('min_price');
            $maxPrice = $request->get('max_price');
            $minDuration = $request->get('min_duration');
            $maxDuration = $request->get('max_duration');
            $onPromotion = $request->get('on_promotion');
            $sortBy = $request->get('sort_by', 'relevance'); // relevance, price_asc, price_desc, duration_asc, duration_desc, name
            $limit = $request->get('limit', 20);

            $services = Service::with('tenant')
                ->active()
                ->when($query, function ($q) use ($query) {
                    $q->where(function ($subQuery) use ($query) {
                        $subQuery->where('name', 'LIKE', "%{$query}%")
                            ->orWhere('description', 'LIKE', "%{$query}%")
                            ->orWhere('category', 'LIKE', "%{$query}%")
                            ->orWhereHas('tenant', function ($tenantQuery) use ($query) {
                                $tenantQuery->where('name', 'LIKE', "%{$query}%");
                            });
                    });
                })
                ->when($category, function ($q) use ($category) {
                    $q->where('category', $category);
                })
                ->when($tenantId, function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                })
                ->when($minPrice, function ($q) use ($minPrice) {
                    $q->where('price', '>=', $minPrice);
                })
                ->when($maxPrice, function ($q) use ($maxPrice) {
                    $q->where('price', '<=', $maxPrice);
                })
                ->when($minDuration, function ($q) use ($minDuration) {
                    $q->where('duration_minutes', '>=', $minDuration);
                })
                ->when($maxDuration, function ($q) use ($maxDuration) {
                    $q->where('duration_minutes', '<=', $maxDuration);
                })
                ->when($onPromotion === 'true', function ($q) {
                    $q->onPromotion();
                });

            // Apply sorting
            switch ($sortBy) {
                case 'price_asc':
                    $services->orderBy('price', 'asc');
                    break;
                case 'price_desc':
                    $services->orderBy('price', 'desc');
                    break;
                case 'duration_asc':
                    $services->orderBy('duration_minutes', 'asc');
                    break;
                case 'duration_desc':
                    $services->orderBy('duration_minutes', 'desc');
                    break;
                case 'name':
                    $services->orderBy('name', 'asc');
                    break;
                default: // relevance
                    if ($query) {
                        // Order by relevance: exact matches first, then partial matches
                        $services->orderByRaw("
                            CASE
                                WHEN name LIKE ? THEN 1
                                WHEN name LIKE ? THEN 2
                                WHEN description LIKE ? THEN 3
                                WHEN category LIKE ? THEN 4
                                ELSE 5
                            END
                        ", [
                            $query,
                            "%{$query}%",
                            "%{$query}%",
                            "%{$query}%"
                        ]);
                    } else {
                        $services->orderBy('name', 'asc');
                    }
                    break;
            }

            $results = $services->limit($limit)->get();

            $formattedResults = $results->map(function ($service) {
                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->formatted_price,
                    'effective_price' => $service->effective_price,
                    'promotion_price' => $service->formatted_promotion_price,
                    'duration' => $service->formatted_duration,
                    'duration_minutes' => $service->duration_minutes,
                    'category' => $service->category,
                    'tenant_id' => $service->tenant_id,
                    'tenant_name' => $service->tenant->name,
                    'image_url' => $service->image_url_with_fallback,
                    'is_on_promotion' => $service->is_on_promotion,
                    'is_currently_on_promotion' => $service->is_currently_on_promotion,
                    'promotion_title' => $service->promotion_title,
                    'promotion_description' => $service->promotion_description,
                    'promotion_discount_percentage' => $service->promotion_discount_percentage,
                    'promotion_end_date' => $service->promotion_end_date?->format('Y-m-d'),
                ];
            });

            // Get search suggestions and filters
            $categories = Service::active()->distinct()->pluck('category')->filter()->values();
            $tenants = Tenant::active()->select('id', 'name')->get();
            $priceRange = Service::active()->selectRaw('MIN(price) as min_price, MAX(price) as max_price')->first();
            $durationRange = Service::active()->selectRaw('MIN(duration_minutes) as min_duration, MAX(duration_minutes) as max_duration')->first();

            return response()->json([
                'success' => true,
                'results' => $formattedResults,
                'total_results' => $results->count(),
                'query' => $query,
                'filters' => [
                    'categories' => $categories,
                    'tenants' => $tenants,
                    'price_range' => [
                        'min' => $priceRange->min_price ?? 0,
                        'max' => $priceRange->max_price ?? 1000
                    ],
                    'duration_range' => [
                        'min' => $durationRange->min_duration ?? 0,
                        'max' => $durationRange->max_duration ?? 300
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Search failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get search suggestions based on partial query
     */
    public function searchSuggestions(Request $request): JsonResponse
    {
        try {
            $query = $request->get('query', '');

            if (strlen($query) < 2) {
                return response()->json([
                    'success' => true,
                    'suggestions' => []
                ]);
            }

            // Get service name suggestions
            $serviceNames = Service::active()
                ->where('name', 'LIKE', "%{$query}%")
                ->distinct()
                ->limit(5)
                ->pluck('name');

            // Get category suggestions
            $categories = Service::active()
                ->where('category', 'LIKE', "%{$query}%")
                ->distinct()
                ->limit(3)
                ->pluck('category');

            // Get tenant name suggestions
            $tenantNames = Tenant::active()
                ->where('name', 'LIKE', "%{$query}%")
                ->limit(3)
                ->pluck('name');

            $suggestions = collect()
                ->merge($serviceNames->map(fn($name) => ['type' => 'service', 'text' => $name]))
                ->merge($categories->map(fn($category) => ['type' => 'category', 'text' => $category]))
                ->merge($tenantNames->map(fn($name) => ['type' => 'salon', 'text' => $name]))
                ->take(10);

            return response()->json([
                'success' => true,
                'suggestions' => $suggestions
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get suggestions',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get popular searches and trending services
     */
    public function getPopularSearches(): JsonResponse
    {
        try {
            // Get most popular categories
            $popularCategories = Service::active()
                ->select('category', DB::raw('COUNT(*) as service_count'))
                ->groupBy('category')
                ->orderBy('service_count', 'desc')
                ->limit(5)
                ->pluck('category');

            // Get trending promotional services
            $trendingServices = Service::with('tenant')
                ->active()
                ->onPromotion()
                ->limit(6)
                ->get()
                ->map(function ($service) {
                    return [
                        'id' => $service->id,
                        'name' => $service->name,
                        'tenant_name' => $service->tenant->name,
                        'category' => $service->category,
                        'promotion_discount_percentage' => $service->promotion_discount_percentage
                    ];
                });

            return response()->json([
                'success' => true,
                'popular_categories' => $popularCategories,
                'trending_services' => $trendingServices
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get popular searches',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Global search across appointments, clients, and services
     */
    public function globalSearch(Request $request): JsonResponse
    {
        try {
            $query = $request->get('query', '');
            $limit = $request->get('limit', 10);
            $user = $request->user();

            if (strlen($query) < 2) {
                return response()->json([
                    'success' => true,
                    'results' => []
                ]);
            }

            $results = collect();

            // Search appointments
            $appointments = Appointment::with(['user', 'service', 'staff'])
                ->when(!$user->hasRole(['Admin', 'Super Admin']), function ($q) use ($user) {
                    $q->where('tenant_id', $user->tenant_id);
                })
                ->where(function ($q) use ($query) {
                    $q->whereHas('user', function ($userQuery) use ($query) {
                        $userQuery->where('name', 'LIKE', "%{$query}%")
                                  ->orWhere('email', 'LIKE', "%{$query}%")
                                  ->orWhere('phone', 'LIKE', "%{$query}%");
                    })
                    ->orWhereHas('service', function ($serviceQuery) use ($query) {
                        $serviceQuery->where('name', 'LIKE', "%{$query}%");
                    })
                    ->orWhere('notes', 'LIKE', "%{$query}%")
                    ->orWhere('service_name', 'LIKE', "%{$query}%");
                })
                ->limit(ceil($limit / 3))
                ->get()
                ->map(function ($appointment) {
                    return [
                        'id' => $appointment->id,
                        'type' => 'appointment',
                        'title' => $appointment->service->name ?? $appointment->service_name ?? 'Appointment',
                        'subtitle' => $appointment->user->name ?? 'Unknown Client',
                        'description' => $appointment->appointment_date->format('M j, Y') . ' at ' . $appointment->appointment_time,
                        'status' => $appointment->status,
                        'time' => $appointment->appointment_time,
                        'date' => $appointment->appointment_date->format('Y-m-d'),
                        'staff_name' => $appointment->staff->name ?? null,
                    ];
                });

            // Search clients
            $clients = User::role('Customer')
//                ->when(!$user->hasRole(['Admin', 'Super Admin']), function ($q) use ($user) {
//                    $q->where('tenant_id', $user->tenant_id);
//                })
                ->where(function ($q) use ($query) {
                    $q->where('name', 'LIKE', "%{$query}%")
                      ->orWhere('email', 'LIKE', "%{$query}%")
                      ->orWhere('phone', 'LIKE', "%{$query}%");
                })
                ->limit(ceil($limit / 3))
                ->get()
                ->map(function ($client) {
                    return [
                        'id' => $client->id,
                        'type' => 'client',
                        'title' => $client->name,
                        'subtitle' => 'Customer',
                        'phone' => $client->phone,
                        'email' => $client->email,
                    ];
                });

            // Search services (remove active scope temporarily for debugging)
            $services = Service::with('tenant')
//                ->when(!$user->hasRole(['Admin', 'Super Admin']), function ($q) use ($user) {
//                    $q->where('tenant_id', $user->tenant_id);
//                })
                ->where(function ($q) use ($query) {
                    $q->where('name', 'LIKE', "%{$query}%")
                      ->orWhere('description', 'LIKE', "%{$query}%")
                      ->orWhere('category', 'LIKE', "%{$query}%");
                })
                ->limit(ceil($limit / 3))
                ->get()
                ->map(function ($service) {
                    return [
                        'id' => $service->id,
                        'type' => 'service',
                        'title' => $service->name,
                        'subtitle' => $service->category,
                        'price' => $service->formatted_price,
                        'category' => $service->category,
                        'tenant_name' => $service->tenant->name ?? null,
                        'image_url' => $service->image_url_with_fallback,
                        'is_active' => $service->is_active, // Add for debugging
                    ];
                });

            $results = $results->merge($appointments)
                             ->merge($clients)
                             ->merge($services)
                             ->take($limit);

            return response()->json([
                'success' => true,
                'results' => $results->values(),
                'debug' => [
                    'query' => $query,
                    'appointments_count' => $appointments->count(),
                    'clients_count' => $clients->count(),
                    'services_count' => $services->count(),
                    'user_tenant_id' => $user->tenant_id,
                    'user_roles' => $user->roles->pluck('name')
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Global search failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Search appointments specifically
     */
    public function searchAppointments(Request $request): JsonResponse
    {
        try {
            $query = $request->get('query', '');
            $limit = $request->get('limit', 10);
            $user = $request->user();

            $appointments = Appointment::with(['user', 'service', 'staff'])
                ->when(!$user->hasRole(['Admin', 'Super Admin']), function ($q) use ($user) {
                    $q->where('tenant_id', $user->tenant_id);
                })
                ->when($query, function ($q) use ($query) {
                    $q->where(function ($subQuery) use ($query) {
                        $subQuery->whereHas('user', function ($userQuery) use ($query) {
                            $userQuery->where('name', 'LIKE', "%{$query}%")
                                      ->orWhere('email', 'LIKE', "%{$query}%")
                                      ->orWhere('phone', 'LIKE', "%{$query}%");
                        })
                        ->orWhereHas('service', function ($serviceQuery) use ($query) {
                            $serviceQuery->where('name', 'LIKE', "%{$query}%");
                        })
                        ->orWhere('notes', 'LIKE', "%{$query}%")
                        ->orWhere('service_name', 'LIKE', "%{$query}%")
                        ->orWhere('status', 'LIKE', "%{$query}%");
                    });
                })
                ->orderBy('appointment_date', 'desc')
                ->limit($limit)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $appointments->map(function ($appointment) {
                    return [
                        'id' => $appointment->id,
                        'type' => 'appointment',
                        'title' => $appointment->service->name ?? $appointment->service_name ?? 'Appointment',
                        'subtitle' => $appointment->user->name ?? 'Unknown Client',
                        'description' => $appointment->appointment_date->format('M j, Y') . ' at ' . $appointment->appointment_time,
                        'status' => $appointment->status,
                        'time' => $appointment->appointment_time,
                        'date' => $appointment->appointment_date->format('Y-m-d'),
                        'staff_name' => $appointment->staff->name ?? null,
                    ];
                })
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Appointment search failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Search clients specifically
     */
    public function searchClients(Request $request): JsonResponse
    {
        try {
            $query = $request->get('query', '');
            $limit = $request->get('limit', 10);
            $user = $request->user();

            $clients = User::role('Customer')
                ->when(!$user->hasRole(['Admin', 'Super Admin']), function ($q) use ($user) {
                    $q->where('tenant_id', $user->tenant_id);
                })
                ->when($query, function ($q) use ($query) {
                    $q->where(function ($subQuery) use ($query) {
                        $subQuery->where('name', 'LIKE', "%{$query}%")
                                ->orWhere('email', 'LIKE', "%{$query}%")
                                ->orWhere('phone', 'LIKE', "%{$query}%");
                    });
                })
                ->orderBy('name')
                ->limit($limit)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $clients->map(function ($client) {
                    return [
                        'id' => $client->id,
                        'type' => 'client',
                        'title' => $client->name,
                        'subtitle' => 'Customer',
                        'phone' => $client->phone,
                        'email' => $client->email,
                    ];
                })
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Client search failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }
}
