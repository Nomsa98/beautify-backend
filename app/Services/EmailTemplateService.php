<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\User;

class EmailTemplateService
{
    public function bookingConfirmation(Appointment $appointment): string
    {
        // Use simple fallback template to avoid Blade rendering issues
        return $this->getFallbackTemplate('booking-confirmation', $appointment);
    }

    public function statusUpdate(Appointment $appointment, string $oldStatus): string
    {
        return view('emails.status-update', compact('appointment', 'oldStatus'))->render();
    }

    public function appointmentReminder(Appointment $appointment): string
    {
        return view('emails.appointment-reminder', compact('appointment'))->render();
    }

    public function staffNewBooking(Appointment $appointment, User $staff): string
    {
        // Use simple fallback template to avoid Blade rendering issues
        return $this->getFallbackTemplate('staff-notification', $appointment);
    }

    public function welcomeEmail(User $user): string
    {
        return view('emails.welcome', compact('user'))->render();
    }

    public function passwordReset(User $user, string $resetUrl): string
    {
        return view('emails.password-reset', compact('user', 'resetUrl'))->render();
    }

    private function getFallbackTemplate(string $type, Appointment $appointment): string
    {
        switch ($type) {
            case 'booking-confirmation':
                return $this->getBookingConfirmationFallback($appointment);
            case 'staff-notification':
                return $this->getStaffNotificationFallback($appointment);
            default:
                return $this->getGenericFallback($appointment);
        }
    }

    private function getBookingConfirmationFallback(Appointment $appointment): string
    {
        $userName = $appointment->user ? $appointment->user->name : 'Valued Customer';
        $tenantName = $appointment->tenant ? $appointment->tenant->name : 'Beauty Salon';
        $appointmentDate = $appointment->appointment_date ? $appointment->appointment_date->format('F j, Y') : 'TBD';
        
        return '<html><head><meta charset="utf-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 20px;"><div style="max-width: 600px; margin: 0 auto;"><h1 style="color: #ec4899; margin-bottom: 20px;">Booking Confirmed!</h1><p>Dear ' . htmlspecialchars($userName) . ',</p><p>Your appointment has been confirmed:</p><div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 15px 0;"><p><strong>Service:</strong> ' . htmlspecialchars($appointment->service_name) . '</p><p><strong>Date:</strong> ' . htmlspecialchars($appointmentDate) . '</p><p><strong>Time:</strong> ' . htmlspecialchars($appointment->appointment_time) . '</p><p><strong>Reference:</strong> ' . htmlspecialchars($appointment->booking_reference) . '</p></div><p>Thank you for choosing ' . htmlspecialchars($tenantName) . '!</p></div></body></html>';
    }

    private function getStaffNotificationFallback(Appointment $appointment): string
    {
        $userName = $appointment->user ? $appointment->user->name : 'Unknown Customer';
        $appointmentDate = $appointment->appointment_date ? $appointment->appointment_date->format('F j, Y') : 'TBD';
        
        return '<html><head><meta charset="utf-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 20px;"><div style="max-width: 600px; margin: 0 auto;"><h1 style="color: #ec4899; margin-bottom: 20px;">New Booking Alert</h1><p>A new booking has been received:</p><div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 15px 0;"><p><strong>Customer:</strong> ' . htmlspecialchars($userName) . '</p><p><strong>Service:</strong> ' . htmlspecialchars($appointment->service_name) . '</p><p><strong>Date:</strong> ' . htmlspecialchars($appointmentDate) . '</p><p><strong>Time:</strong> ' . htmlspecialchars($appointment->appointment_time) . '</p><p><strong>Reference:</strong> ' . htmlspecialchars($appointment->booking_reference) . '</p></div></div></body></html>';
    }

    private function getGenericFallback(Appointment $appointment): string
    {
        $appointmentDate = $appointment->appointment_date ? $appointment->appointment_date->format('F j, Y') : 'TBD';
        
        return '<html><head><meta charset="utf-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 20px;"><div style="max-width: 600px; margin: 0 auto;"><h1 style="color: #ec4899; margin-bottom: 20px;">Appointment Update</h1><p><strong>Reference:</strong> ' . htmlspecialchars($appointment->booking_reference) . '</p><p><strong>Service:</strong> ' . htmlspecialchars($appointment->service_name) . '</p><p><strong>Date:</strong> ' . htmlspecialchars($appointmentDate) . ' at ' . htmlspecialchars($appointment->appointment_time) . '</p></div></body></html>';
    }
}
