<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum', 'check.license']);
    }

    /**
     * Get financial reports
     */
    public function financialReports(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());
        
        // Revenue by period
        $revenueByDay = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->selectRaw('DATE(appointment_date) as date, SUM(total_price) as revenue')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Revenue by service
        $revenueByService = Appointment::where('appointments.tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->join('services', 'appointments.service_id', '=', 'services.id')
            ->selectRaw('services.name, SUM(appointments.total_price) as revenue, COUNT(*) as bookings')
            ->groupBy('services.id', 'services.name')
            ->orderByDesc('revenue')
            ->get();

        // Revenue by staff
        $revenueByStaff = Appointment::where('appointments.tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->join('users', 'appointments.staff_id', '=', 'users.id')
            ->selectRaw('users.name, SUM(appointments.total_price) as revenue, COUNT(*) as appointments')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('revenue')
            ->get();

        // Monthly comparison
        $currentMonth = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereMonth('appointment_date', Carbon::now()->month)
            ->whereYear('appointment_date', Carbon::now()->year)
            ->sum('total_price');

        $previousMonth = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereMonth('appointment_date', Carbon::now()->subMonth()->month)
            ->whereYear('appointment_date', Carbon::now()->subMonth()->year)
            ->sum('total_price');

        $monthlyGrowth = $previousMonth > 0 ? (($currentMonth - $previousMonth) / $previousMonth) * 100 : 0;

        return response()->json([
            'revenue_by_day' => $revenueByDay,
            'revenue_by_service' => $revenueByService,
            'revenue_by_staff' => $revenueByStaff,
            'current_month_revenue' => $currentMonth,
            'previous_month_revenue' => $previousMonth,
            'monthly_growth' => round($monthlyGrowth, 2),
            'total_period_revenue' => $revenueByDay->sum('revenue')
        ]);
    }

    /**
     * Get appointment analytics
     */
    public function appointmentAnalytics(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());

        // Appointment status breakdown
        $statusBreakdown = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();

        // Peak hours analysis
        $peakHours = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->selectRaw('HOUR(appointment_time) as hour, COUNT(*) as bookings')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();

        // Popular services
        $popularServices = Appointment::where('appointments.tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->join('services', 'appointments.service_id', '=', 'services.id')
            ->selectRaw('services.name, COUNT(*) as bookings, AVG(appointments.total_price) as avg_price')
            ->groupBy('services.id', 'services.name')
            ->orderByDesc('bookings')
            ->limit(10)
            ->get();

        // Cancellation rate
        $totalAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->count();

        $cancelledAppointments = Appointment::where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->where('status', 'cancelled')
            ->count();

        $cancellationRate = $totalAppointments > 0 ? ($cancelledAppointments / $totalAppointments) * 100 : 0;

        // Average appointment value
        $avgAppointmentValue = Appointment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->avg('total_price');

        return response()->json([
            'status_breakdown' => $statusBreakdown,
            'peak_hours' => $peakHours,
            'popular_services' => $popularServices,
            'total_appointments' => $totalAppointments,
            'cancelled_appointments' => $cancelledAppointments,
            'cancellation_rate' => round($cancellationRate, 2),
            'avg_appointment_value' => round($avgAppointmentValue ?? 0, 2)
        ]);
    }

    /**
     * Get client analytics
     */
    public function clientAnalytics(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());

        // New clients by month
        $newClientsByMonth = Client::where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, COUNT(*) as count')
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        // Client retention (clients with repeat visits)
        $repeatClients = DB::table('appointments')
            ->where('tenant_id', $tenantId)
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->selectRaw('client_id, COUNT(*) as visit_count')
            ->groupBy('client_id')
            ->having('visit_count', '>', 1)
            ->count();

        $totalClients = Client::where('tenant_id', $tenantId)->count();
        $retentionRate = $totalClients > 0 ? ($repeatClients / $totalClients) * 100 : 0;

        // Top spending clients
        $topClients = Appointment::where('appointments.tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->join('clients', 'appointments.client_id', '=', 'clients.id')
            ->selectRaw('clients.name, clients.email, SUM(appointments.total_price) as total_spent, COUNT(*) as visits')
            ->groupBy('clients.id', 'clients.name', 'clients.email')
            ->orderByDesc('total_spent')
            ->limit(10)
            ->get();

        // Client demographics (age groups)
        $ageGroups = Client::where('tenant_id', $tenantId)
            ->selectRaw('
                CASE 
                    WHEN TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) < 25 THEN "Under 25"
                    WHEN TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) BETWEEN 25 AND 34 THEN "25-34"
                    WHEN TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) BETWEEN 35 AND 44 THEN "35-44"
                    WHEN TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) BETWEEN 45 AND 54 THEN "45-54"
                    WHEN TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) >= 55 THEN "55+"
                    ELSE "Unknown"
                END as age_group,
                COUNT(*) as count
            ')
            ->whereNotNull('date_of_birth')
            ->groupBy('age_group')
            ->get();

        return response()->json([
            'new_clients_by_month' => $newClientsByMonth,
            'retention_rate' => round($retentionRate, 2),
            'repeat_clients' => $repeatClients,
            'total_clients' => $totalClients,
            'top_clients' => $topClients,
            'age_groups' => $ageGroups
        ]);
    }

    /**
     * Get staff performance analytics
     */
    public function staffPerformance(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());

        // Staff performance metrics
        $staffPerformance = User::where('tenant_id', $tenantId)
            ->whereHas('roles', function($query) {
                $query->whereIn('name', ['staff', 'manager']);
            })
            ->with(['appointments' => function($query) use ($startDate, $endDate) {
                $query->whereBetween('appointment_date', [$startDate, $endDate]);
            }])
            ->get()
            ->map(function($staff) use ($startDate, $endDate) {
                $appointments = $staff->appointments;
                $completedAppointments = $appointments->where('status', 'completed');
                
                return [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'specialization' => $staff->specialization,
                    'total_appointments' => $appointments->count(),
                    'completed_appointments' => $completedAppointments->count(),
                    'revenue_generated' => $completedAppointments->sum('total_price'),
                    'avg_appointment_value' => $completedAppointments->count() > 0 ? 
                        $completedAppointments->avg('total_price') : 0,
                    'completion_rate' => $appointments->count() > 0 ? 
                        ($completedAppointments->count() / $appointments->count()) * 100 : 0
                ];
            });

        // Staff utilization (appointments per day)
        $workingDays = Carbon::parse($startDate)->diffInWeekdays(Carbon::parse($endDate));
        $staffUtilization = $staffPerformance->map(function($staff) use ($workingDays) {
            return [
                'name' => $staff['name'],
                'appointments_per_day' => $workingDays > 0 ? 
                    round($staff['total_appointments'] / $workingDays, 2) : 0
            ];
        });

        return response()->json([
            'staff_performance' => $staffPerformance,
            'staff_utilization' => $staffUtilization,
            'top_performer' => $staffPerformance->sortByDesc('revenue_generated')->first(),
            'total_staff' => $staffPerformance->count()
        ]);
    }

    /**
     * Export reports data
     */
    public function exportReports(Request $request)
    {
        $user = $request->user();
        $reportType = $request->get('type', 'financial');
        
        $data = match($reportType) {
            'financial' => $this->financialReports($request)->getData(),
            'appointments' => $this->appointmentAnalytics($request)->getData(),
            'clients' => $this->clientAnalytics($request)->getData(),
            'staff' => $this->staffPerformance($request)->getData(),
            default => []
        };

        return response()->json([
            'report_type' => $reportType,
            'generated_at' => Carbon::now()->toISOString(),
            'generated_by' => $user->name,
            'data' => $data
        ]);
    }
}
