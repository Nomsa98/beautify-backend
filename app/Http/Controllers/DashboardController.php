<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Service;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get dashboard statistics based on user role
     */
    public function getStats(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = $user->roles->first()?->name ?? 'Customer';

        switch ($userRole) {
            case 'Owner':
            case 'Manager':
                return $this->getOwnerManagerStats($user);
            case 'Staff':
                return $this->getStaffStats($user);
            case 'Receptionist':
                return $this->getReceptionistStats($user);
            case 'Customer':
                return $this->getCustomerStats($user);
            default:
                return $this->getCustomerStats($user);
        }
    }

    private function getOwnerManagerStats(User $user): JsonResponse
    {
        $tenantId = $user->tenant_id;
        $today = Carbon::today();

        // Today's revenue from completed appointments
        $todayRevenue = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->where('status', 'completed')
            ->with('service')
            ->get()
            ->sum(function ($appointment) {
                return $appointment->service->price ?? 0;
            });

        // Today's appointments count
        $todayAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->count();

        // Active staff count
        $activeStaff = User::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereHas('roles', function ($query) {
                $query->whereIn('name', ['Staff', 'Manager', 'Receptionist']);
            })
            ->count();

        // Total services offered
        $totalServices = Service::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->count();

        // This week's revenue
        $weekStart = Carbon::now()->startOfWeek();
        $weekRevenue = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$weekStart, Carbon::now()])
            ->where('status', 'completed')
            ->with('service')
            ->get()
            ->sum(function ($appointment) {
                return $appointment->service->price ?? 0;
            });

        // This month's appointments
        $monthStart = Carbon::now()->startOfMonth();
        $monthAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$monthStart, Carbon::now()])
            ->count();

        // Pending appointments
        $pendingAppointments = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'pending')
            ->count();

        // Confirmed appointments
        $confirmedAppointments = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'confirmed')
            ->count();

        // Revenue trend (last 7 days)
        $revenueTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dayRevenue = Appointment::where('tenant_id', $tenantId)
                ->whereDate('appointment_date', $date)
                ->where('status', 'completed')
                ->with('service')
                ->get()
                ->sum(function ($appointment) {
                    return $appointment->service->price ?? 0;
                });
            $revenueTrend[] = [
                'date' => $date->format('M d'),
                'revenue' => $dayRevenue
            ];
        }

        // Appointment status distribution
        $appointmentStats = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', '>=', $monthStart)
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->get();

        // Monthly appointment trend
        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $monthCount = Appointment::where('tenant_id', $tenantId)
                ->whereYear('appointment_date', $month->year)
                ->whereMonth('appointment_date', $month->month)
                ->count();
            $monthlyTrend[] = [
                'month' => $month->format('M Y'),
                'appointments' => $monthCount
            ];
        }

        // Service category performance - Fixed GROUP BY issue
        $serviceCategoryPerformance = DB::table('services')
            ->where('tenant_id', $tenantId)
            ->select('category', DB::raw('count(*) as service_count'))
            ->addSelect(DB::raw('COALESCE((SELECT count(*) FROM appointments WHERE appointments.service_id IN (SELECT id FROM services s2 WHERE s2.category = services.category AND s2.tenant_id = ' . $tenantId . ') AND appointment_date >= "' . Carbon::now()->startOfMonth()->format('Y-m-d H:i:s') . '"), 0) as appointments_count'))
            ->groupBy('category')
            ->get();

        // Calendar data (appointments for current month)
        $calendarData = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$monthStart, Carbon::now()->endOfMonth()])
            ->with(['customer', 'service', 'staff'])
            ->get()
            ->map(function ($appointment) {
                return [
                    'id' => $appointment->id,
                    'title' => $appointment->service_name,
                    'start' => $appointment->appointment_date->format('Y-m-d') . 'T' . $appointment->appointment_time,
                    'customer' => $appointment->customer->name ?? 'Unknown',
                    'staff' => $appointment->staff->name ?? 'Unassigned',
                    'status' => $appointment->status,
                    'price' => $appointment->price,
                    'phone' => $appointment->phone,
                    'notes' => $appointment->notes
                ];
            });

        // Popular services (top 5)
        $popularServices = Service::where('tenant_id', $tenantId)
            ->withCount(['appointments' => function ($query) use ($monthStart) {
                $query->where('appointment_date', '>=', $monthStart);
            }])
            ->orderBy('appointments_count', 'desc')
            ->limit(5)
            ->get();

        // Recent appointments
        $recentAppointments = Appointment::where('tenant_id', $tenantId)
            ->with(['customer', 'service', 'staff'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'role' => 'Owner/Manager',
            'stats' => [
                'today_revenue' => $todayRevenue,
                'today_appointments' => $todayAppointments,
                'active_staff' => $activeStaff,
                'total_services' => $totalServices,
                'week_revenue' => $weekRevenue,
                'month_appointments' => $monthAppointments,
                'pending_appointments' => $pendingAppointments,
                'confirmed_appointments' => $confirmedAppointments,
            ],
            'popular_services' => $popularServices,
            'recent_appointments' => $recentAppointments,
            'revenue_trend' => $revenueTrend,
            'appointment_stats' => $appointmentStats,
            'monthly_trend' => $monthlyTrend,
            'category_performance' => $serviceCategoryPerformance,
            'calendar_data' => $calendarData
        ]);
    }

    private function getStaffStats(User $user): JsonResponse
    {
        $today = Carbon::today();

        // My appointments today
        $myAppointments = Appointment::where('staff_id', $user->id)
            ->whereDate('appointment_date', $today)
            ->count();

        // My completed appointments today
        $completedToday = Appointment::where('staff_id', $user->id)
            ->whereDate('appointment_date', $today)
            ->where('status', 'completed')
            ->count();

        // My upcoming appointments today
        $upcomingToday = Appointment::where('staff_id', $user->id)
            ->whereDate('appointment_date', $today)
            ->whereIn('status', ['confirmed', 'in_progress'])
            ->count();

        // Total working hours today (estimated based on appointments)
        $todayHours = Appointment::where('staff_id', $user->id)
            ->whereDate('appointment_date', $today)
            ->with('service')
            ->get()
            ->sum(function ($appointment) {
                return ($appointment->service->duration_minutes ?? 60) / 60;
            });

        // This week's earnings
        $weekStart = Carbon::now()->startOfWeek();
        $weekEarnings = Appointment::where('staff_id', $user->id)
            ->whereBetween('appointment_date', [$weekStart, Carbon::now()])
            ->where('status', 'completed')
            ->with('service')
            ->get()
            ->sum(function ($appointment) {
                $servicePrice = $appointment->service->price ?? 0;
                $commissionRate = $user->commission_rate ?? 0;
                return $servicePrice * ($commissionRate / 100);
            });

        // My upcoming appointments
        $upcomingAppointments = Appointment::where('staff_id', $user->id)
            ->where('appointment_date', '>=', Carbon::now())
            ->with(['customer', 'service'])
            ->orderBy('appointment_date')
            ->limit(5)
            ->get();

        // My performance trend (last 7 days)
        $performanceTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dayAppointments = Appointment::where('staff_id', $user->id)
                ->whereDate('appointment_date', $date)
                ->where('status', 'completed')
                ->count();
            $performanceTrend[] = [
                'date' => $date->format('M d'),
                'appointments' => $dayAppointments
            ];
        }

        // My service distribution
        $myServices = Appointment::where('staff_id', $user->id)
            ->where('appointment_date', '>=', Carbon::now()->startOfMonth())
            ->with('service')
            ->get()
            ->groupBy('service.name')
            ->map(function ($appointments, $serviceName) {
                return [
                    'name' => $serviceName,
                    'count' => $appointments->count()
                ];
            })
            ->values();

        // My calendar data
        $myCalendarData = Appointment::where('staff_id', $user->id)
            ->whereBetween('appointment_date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])
            ->with(['customer', 'service'])
            ->get()
            ->map(function ($appointment) {
                return [
                    'id' => $appointment->id,
                    'title' => $appointment->service_name,
                    'start' => $appointment->appointment_date->format('Y-m-d') . 'T' . $appointment->appointment_time,
                    'customer' => $appointment->customer->name ?? 'Unknown',
                    'status' => $appointment->status,
                    'price' => $appointment->price,
                    'phone' => $appointment->phone
                ];
            });

        return response()->json([
            'role' => 'Staff',
            'stats' => [
                'my_appointments' => $myAppointments,
                'completed_today' => $completedToday,
                'upcoming_today' => $upcomingToday,
                'today_hours' => round($todayHours, 1),
                'week_earnings' => $weekEarnings,
            ],
            'upcoming_appointments' => $upcomingAppointments,
            'performance_trend' => $performanceTrend,
            'my_services' => $myServices,
            'calendar_data' => $myCalendarData
        ]);
    }

    private function getReceptionistStats(User $user): JsonResponse
    {
        $tenantId = $user->tenant_id;
        $today = Carbon::today();

        // Today's appointments
        $todayAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->count();

        // Check-ins today
        $checkInsToday = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->where('status', 'checked_in')
            ->count();

        // Pending appointments
        $pendingAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->where('status', 'confirmed')
            ->count();

        // Today's payments collected
        $todayPayments = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->where('status', 'completed')
            ->with('service')
            ->get()
            ->sum(function ($appointment) {
                return $appointment->service->price ?? 0;
            });

        // Today's schedule
        $todaySchedule = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->with(['customer', 'service', 'staff'])
            ->orderBy('appointment_time')
            ->get();

        // Hourly appointment distribution
        $hourlyDistribution = Appointment::where('tenant_id', $tenantId)
            ->whereDate('appointment_date', $today)
            ->get()
            ->groupBy(function ($appointment) {
                return Carbon::parse($appointment->appointment_time)->format('H:00');
            })
            ->map(function ($appointments, $hour) {
                return [
                    'hour' => $hour,
                    'count' => $appointments->count()
                ];
            })
            ->values();

        // Calendar data for receptionist
        $calendarData = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])
            ->with(['customer', 'service', 'staff'])
            ->get()
            ->map(function ($appointment) {
                return [
                    'id' => $appointment->id,
                    'title' => $appointment->service_name,
                    'start' => $appointment->appointment_date->format('Y-m-d') . 'T' . $appointment->appointment_time,
                    'customer' => $appointment->customer->name ?? 'Unknown',
                    'staff' => $appointment->staff->name ?? 'Unassigned',
                    'status' => $appointment->status,
                    'price' => $appointment->price,
                    'phone' => $appointment->phone
                ];
            });

        return response()->json([
            'role' => 'Receptionist',
            'stats' => [
                'today_appointments' => $todayAppointments,
                'checkins' => $checkInsToday,
                'pending_appointments' => $pendingAppointments,
                'today_revenue' => $todayPayments,
            ],
            'today_schedule' => $todaySchedule,
            'hourly_distribution' => $hourlyDistribution,
            'calendar_data' => $calendarData
        ]);
    }

    private function getCustomerStats(User $user): JsonResponse
    {
        // My upcoming bookings
        $myBookings = Appointment::where('user_id', $user->id)
            ->where('appointment_date', '>=', Carbon::now())
            ->count();

        // My favorite services count
        $favoriteServices = $user->favoriteServices()->count();

        // Available salons count (tenants with active services)
        $availableSalons = DB::table('tenants')
            ->join('services', 'tenants.id', '=', 'services.tenant_id')
            ->where('services.is_active', true)
            ->distinct('tenants.id')
            ->count();

        // My appointment history
        $appointmentHistory = Appointment::where('user_id', $user->id)
            ->with(['service', 'staff', 'tenant'])
            ->orderBy('appointment_date', 'desc')
            ->limit(5)
            ->get();

        // Recommended services (popular services from different salons)
        $recommendedServices = Service::where('is_active', true)
            ->withCount('appointments')
            ->with(['tenant'])
            ->orderBy('appointments_count', 'desc')
            ->limit(6)
            ->get();

        // My spending trend (last 6 months)
        $spendingTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $monthSpending = Appointment::where('user_id', $user->id)
                ->whereYear('appointment_date', $month->year)
                ->whereMonth('appointment_date', $month->month)
                ->where('status', 'completed')
                ->sum('price');
            $spendingTrend[] = [
                'month' => $month->format('M Y'),
                'spending' => $monthSpending
            ];
        }

        // My service preferences
        $servicePreferences = Appointment::where('user_id', $user->id)
            ->with('service')
            ->get()
            ->groupBy('service.category')
            ->map(function ($appointments, $category) {
                return [
                    'category' => $category,
                    'count' => $appointments->count(),
                    'total_spent' => $appointments->sum('price')
                ];
            })
            ->values();

        // My calendar data
        $myCalendarData = Appointment::where('user_id', $user->id)
            ->whereBetween('appointment_date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])
            ->with(['service', 'staff', 'tenant'])
            ->get()
            ->map(function ($appointment) {
                return [
                    'id' => $appointment->id,
                    'title' => $appointment->service_name,
                    'start' => $appointment->appointment_date->format('Y-m-d') . 'T' . $appointment->appointment_time,
                    'salon' => $appointment->tenant->name ?? 'Unknown Salon',
                    'staff' => $appointment->staff->name ?? 'Unassigned',
                    'status' => $appointment->status,
                    'price' => $appointment->price
                ];
            });

        // Total spent this year
        $yearSpent = Appointment::where('user_id', $user->id)
            ->whereYear('appointment_date', Carbon::now()->year)
            ->where('status', 'completed')
            ->sum('price');

        // Total visits this year
        $yearVisits = Appointment::where('user_id', $user->id)
            ->whereYear('appointment_date', Carbon::now()->year)
            ->where('status', 'completed')
            ->count();

        return response()->json([
            'role' => 'Customer',
            'stats' => [
                'my_bookings' => $myBookings,
                'favorite_services' => $favoriteServices,
                'available_salons' => $availableSalons,
                'year_spent' => $yearSpent,
                'year_visits' => $yearVisits,
            ],
            'appointment_history' => $appointmentHistory,
            'recommended_services' => $recommendedServices,
            'spending_trend' => $spendingTrend,
            'service_preferences' => $servicePreferences,
            'calendar_data' => $myCalendarData
        ]);
    }
}
