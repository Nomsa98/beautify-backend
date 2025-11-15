<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send reminder emails for appointments scheduled for tomorrow';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        
        // Get all confirmed appointments for tomorrow
        $appointments = Appointment::with(['user', 'tenant'])
            ->where('appointment_date', $tomorrow)
            ->where('status', 'confirmed')
            ->get();

        if ($appointments->isEmpty()) {
            $this->info('No confirmed appointments found for tomorrow.');
            return 0;
        }

        $notificationService = app(NotificationService::class);
        $sentCount = 0;
        $failedCount = 0;

        foreach ($appointments as $appointment) {
            try {
                $success = $notificationService->sendAppointmentReminder($appointment);
                
                if ($success) {
                    $sentCount++;
                    $this->info("Reminder sent for appointment {$appointment->booking_reference} to {$appointment->user->email}");
                } else {
                    $failedCount++;
                    $this->error("Failed to send reminder for appointment {$appointment->booking_reference}");
                }
            } catch (\Exception $e) {
                $failedCount++;
                $this->error("Error sending reminder for appointment {$appointment->booking_reference}: " . $e->getMessage());
            }
        }

        $this->info("Reminder sending completed. Sent: {$sentCount}, Failed: {$failedCount}");
        
        return 0;
    }
}
