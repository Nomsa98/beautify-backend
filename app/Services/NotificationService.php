<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Tenant;

class NotificationService
{
    protected ResendEmailService $emailService;

    public function __construct(ResendEmailService $emailService)
    {
        $this->emailService = $emailService;
    }

    public function sendBookingConfirmation(Appointment $appointment): bool
    {
        // Ensure relationships are loaded
        $appointment->load(['user', 'tenant', 'service']);
        
        $template = new EmailTemplateService();
        
        $emailData = [
            'to' => [$appointment->user->email],
            'subject' => 'Booking Confirmation - ' . $appointment->tenant->name,
            'html' => $template->bookingConfirmation($appointment),
            'tags' => ['booking-confirmation', 'tenant-' . $appointment->tenant_id]
        ];

        return $this->emailService->sendEmail($emailData);
    }

    public function sendBookingStatusUpdate(Appointment $appointment, string $oldStatus): bool
    {
        // Ensure relationships are loaded
        $appointment->load(['user', 'tenant', 'service']);
        
        $template = new EmailTemplateService();
        
        $emailData = [
            'to' => [$appointment->user->email],
            'subject' => 'Appointment ' . ucfirst($appointment->status) . ' - ' . $appointment->tenant->name,
            'html' => $template->statusUpdate($appointment, $oldStatus),
            'tags' => ['status-update', 'tenant-' . $appointment->tenant_id]
        ];

        return $this->emailService->sendEmail($emailData);
    }

    public function sendAppointmentReminder(Appointment $appointment): bool
    {
        // Ensure relationships are loaded
        $appointment->load(['user', 'tenant', 'service']);
        
        $template = new EmailTemplateService();
        
        $emailData = [
            'to' => [$appointment->user->email],
            'subject' => 'Appointment Reminder - Tomorrow at ' . $appointment->appointment_time,
            'html' => $template->appointmentReminder($appointment),
            'tags' => ['reminder', 'tenant-' . $appointment->tenant_id]
        ];

        return $this->emailService->sendEmail($emailData);
    }

    public function notifyStaffNewBooking(Appointment $appointment): bool
    {
        // Ensure relationships are loaded
        $appointment->load(['user', 'tenant', 'service']);
        
        $staffUsers = User::whereHas('roles', function($query) {
            $query->whereIn('name', ['Owner', 'Manager', 'Staff']);
        })->where('tenant_id', $appointment->tenant_id)->get();

        $template = new EmailTemplateService();
        $results = [];

        foreach ($staffUsers as $staff) {
            $emailData = [
                'to' => [$staff->email],
                'subject' => 'New Booking Received - ' . $appointment->service_name,
                'html' => $template->staffNewBooking($appointment, $staff),
                'tags' => ['staff-notification', 'tenant-' . $appointment->tenant_id]
            ];

            $results[] = $this->emailService->sendEmail($emailData);
        }

        return !in_array(false, $results);
    }
}
