<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New Booking Notification</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa; }
        .container { max-width: 600px; margin: 0 auto; background: white; }
        .header { background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; padding: 30px; text-align: center; }
        .content { padding: 30px; }
        .booking-details { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .detail-row { display: flex; justify-content: space-between; margin: 10px 0; padding: 8px 0; border-bottom: 1px solid #e9ecef; }
        .detail-label { font-weight: bold; color: #6c757d; }
        .detail-value { color: #212529; }
        .status-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; text-transform: uppercase; background: #fff3cd; color: #856404; }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 14px; color: #6c757d; }
        .btn { display: inline-block; padding: 12px 24px; background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; text-decoration: none; border-radius: 6px; font-weight: bold; margin: 10px 0; }
        .alert { background: #e7f3ff; padding: 15px; border-radius: 6px; margin: 20px 0; border-left: 4px solid #0066cc; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔔 New Booking Alert</h1>
            <p>A new appointment has been booked</p>
        </div>
        
        <div class="content">
            <p>Hello {{ $staff->name }},</p>
            
            <p>A new booking has been received for <strong>{{ $appointment->tenant->name }}</strong>. Please review the details below and take appropriate action.</p>
            
            <div class="alert">
                <h4 style="margin-top: 0; color: #0066cc;">📅 New Appointment</h4>
                <p style="margin-bottom: 0;">
                    <strong>{{ $appointment->service_name }}</strong> on 
                    <strong>{{ $appointment->appointment_date->format('l, F j, Y') }}</strong> at 
                    <strong>{{ $appointment->appointment_time }}</strong>
                </p>
            </div>
            
            <div class="booking-details">
                <h3 style="margin-top: 0; color: #ec4899;">Booking Details</h3>
                
                <div class="detail-row">
                    <span class="detail-label">Booking Reference:</span>
                    <span class="detail-value"><strong>{{ $appointment->booking_reference }}</strong></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Customer:</span>
                    <span class="detail-value">{{ $appointment->user->name }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value">{{ $appointment->user->email }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Phone:</span>
                    <span class="detail-value">{{ $appointment->phone }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Service:</span>
                    <span class="detail-value">{{ $appointment->service_name }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Date & Time:</span>
                    <span class="detail-value">{{ $appointment->appointment_date->format('l, F j, Y') }} at {{ $appointment->appointment_time }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Duration:</span>
                    <span class="detail-value">{{ $appointment->duration_minutes }} minutes</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Price:</span>
                    <span class="detail-value">R{{ number_format($appointment->price, 2) }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Status:</span>
                    <span class="detail-value">
                        <span class="status-badge">{{ ucfirst($appointment->status) }}</span>
                    </span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Booking Type:</span>
                    <span class="detail-value">{{ $appointment->is_guest_booking ? 'Guest Booking' : 'Customer Booking' }}</span>
                </div>
            </div>
            
            @if($appointment->notes)
            <div style="background: #f0f9ff; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #0369a1;">💬 Customer Notes:</h4>
                <p style="margin-bottom: 0; font-style: italic;">"{{ $appointment->notes }}"</p>
            </div>
            @endif
            
            <div style="background: #fef3c7; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #92400e;">⚡ Action Required:</h4>
                <ul style="margin-bottom: 0; color: #92400e;">
                    <li>Review the booking details</li>
                    <li>Confirm or update the appointment status</li>
                    <li>Contact the customer if needed</li>
                    <li>Update your schedule accordingly</li>
                </ul>
            </div>
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="{{ config('app.frontend_url') }}/appointments" class="btn">
                    Manage Appointments
                </a>
            </div>
        </div>
        
        <div class="footer">
            <p><strong>{{ $appointment->tenant->name }}</strong> - Staff Notification</p>
            <p>Stay on top of your bookings and provide excellent service!</p>
            <p style="font-size: 12px; margin-top: 20px;">
                This is an automated notification. Please do not reply to this message.
            </p>
        </div>
    </div>
</body>
</html>
