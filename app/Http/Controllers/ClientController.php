<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Client;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class ClientController extends Controller
{
    /**
     * Get clients list with filtering and search
     */
    public function index(Request $request): JsonResponse
    {
        if (!$request->user()->can('view clients')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $tenantId = $request->user()->tenant_id;
        
        $query = Client::where('tenant_id', $tenantId)
            ->with(['appointments' => function ($q) {
                $q->orderBy('appointment_date', 'desc')->limit(5);
            }]);

        // Search functionality
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('is_active', $request->status === 'active');
        }

        // Filter by date range
        if ($request->has('date_from') && $request->date_from) {
            $query->where('created_at', '>=', $request->date_from);
        }
        
        if ($request->has('date_to') && $request->date_to) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        $clients = $query->orderBy('name')->paginate(20);

        return response()->json([
            'clients' => $clients,
            'stats' => $this->getClientStats($tenantId)
        ]);
    }

    /**
     * Get client statistics
     */
    private function getClientStats($tenantId): array
    {
        $totalClients = Client::where('tenant_id', $tenantId)->count();

        $activeThisMonth = Client::where('tenant_id', $tenantId)
            ->whereHas('appointments', function ($q) {
                $q->where('appointment_date', '>=', Carbon::now()->startOfMonth());
            })
            ->count();

        $newThisWeek = Client::where('tenant_id', $tenantId)
            ->where('created_at', '>=', Carbon::now()->startOfWeek())
            ->count();

        // VIP clients (clients with 10+ appointments)
        $vipClients = Client::where('tenant_id', $tenantId)
            ->withCount('appointments')
            ->having('appointments_count', '>=', 10)
            ->count();

        return [
            'total_clients' => $totalClients,
            'active_this_month' => $activeThisMonth,
            'new_this_week' => $newThisWeek,
            'vip_clients' => $vipClients
        ];
    }

    /**
     * Store a new client
     */
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->can('create clients')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $tenantId = $request->user()->tenant_id;
        
        // Check if client already exists for this tenant
        $existingClient = Client::where('tenant_id', $tenantId)
            ->where('email', $request->email)
            ->first();
            
        if ($existingClient) {
            return response()->json([
                'message' => 'Client with this email already exists'
            ], 422);
        }

        $data = $validator->validated();
        $data['tenant_id'] = $tenantId;
        $data['is_active'] = true;

        $client = Client::create($data);

        return response()->json([
            'message' => 'Client created successfully',
            'client' => $client
        ], 201);
    }

    /**
     * Show client details
     */
    public function show(Request $request, Client $client): JsonResponse
    {
        if (!$request->user()->can('view clients') || 
            $client->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $client->load([
            'appointments' => function ($q) {
                $q->with(['service', 'staff'])->orderBy('appointment_date', 'desc');
            }
        ]);

        // Get client statistics
        $stats = [
            'total_appointments' => $client->appointments->count(),
            'completed_appointments' => $client->appointments->where('status', 'completed')->count(),
            'cancelled_appointments' => $client->appointments->where('status', 'cancelled')->count(),
            'total_spent' => $client->appointments->where('status', 'completed')->sum('price'),
            'last_visit' => $client->appointments->where('status', 'completed')->first()?->appointment_date
        ];

        return response()->json([
            'client' => $client,
            'stats' => $stats
        ]);
    }

    /**
     * Update client information
     */
    public function update(Request $request, Client $client): JsonResponse
    {
        if (!$request->user()->can('edit clients') || 
            $client->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:clients,email,' . $client->id],
            'phone' => ['required', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $client->update($validator->validated());

        return response()->json([
            'message' => 'Client updated successfully',
            'client' => $client
        ]);
    }

    /**
     * Soft delete client (deactivate)
     */
    public function destroy(Request $request, Client $client): JsonResponse
    {
        if (!$request->user()->can('delete clients') || 
            $client->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $client->update(['is_active' => false]);

        return response()->json([
            'message' => 'Client deactivated successfully'
        ]);
    }

    /**
     * Get client appointment history
     */
    public function appointments(Request $request, Client $client): JsonResponse
    {
        if (!$request->user()->can('view clients') || 
            $client->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $appointments = $client->appointments()
            ->with(['service', 'staff'])
            ->orderBy('appointment_date', 'desc')
            ->paginate(10);

        return response()->json([
            'appointments' => $appointments
        ]);
    }

    /**
     * Export clients data
     */
    public function export(Request $request): JsonResponse
    {
        if (!$request->user()->can('export clients')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $tenantId = $request->user()->tenant_id;
        
        $clients = Client::where('tenant_id', $tenantId)
            ->with(['appointments'])
            ->get()
            ->map(function ($client) {
                return [
                    'name' => $client->name,
                    'email' => $client->email,
                    'phone' => $client->phone,
                    'date_of_birth' => $client->date_of_birth,
                    'address' => $client->address,
                    'emergency_contact' => $client->emergency_contact,
                    'emergency_phone' => $client->emergency_phone,
                    'total_appointments' => $client->appointments->count(),
                    'completed_appointments' => $client->appointments->where('status', 'completed')->count(),
                    'total_spent' => $client->appointments->where('status', 'completed')->sum('price'),
                    'last_visit' => $client->appointments->where('status', 'completed')->first()?->appointment_date,
                    'created_at' => $client->created_at,
                    'is_active' => $client->is_active
                ];
            });

        return response()->json([
            'clients' => $clients,
            'exported_at' => now(),
            'total_records' => $clients->count()
        ]);
    }
}
