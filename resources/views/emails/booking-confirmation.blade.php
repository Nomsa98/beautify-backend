<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Booking Confirmation</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa; }
        .container { max-width: 600px; margin: 0 auto; background: white; }
        .header { background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; padding: 30px; text-align: center; }
        .content { padding: 30px; }
        .booking-details { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .detail-row { display: flex; justify-content: space-between; margin: 10px 0; padding: 8px 0; border-bottom: 1px solid #e9ecef; }
        .detail-label { font-weight: bold; color: #6c757d; }
        .detail-value { color: #212529; }
        .status-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1edff; color: #0c5460; }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 14px; color: #6c757d; }
        .btn { display: inline-block; padding: 12px 24px; background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; text-decoration: none; border-radius: 6px; font-weight: bold; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Booking Confirmed!</h1>
            <p>Your appointment has been successfully booked</p>
        </div>
        
        <div class="content">
            <p>Dear {{ $appointment->user->name }},</p>
            
            <p>Thank you for booking with <strong>{{ $appointment->tenant->name }}</strong>. Your appointment has been confirmed and we look forward to serving you!</p>
            
            <div class="booking-details">
                <h3 style="margin-top: 0; color: #ec4899;">Booking Details</h3>
                
                <div class="detail-row">
                    <span class="detail-label">Booking Reference:</span>
                    <span class="detail-value"><strong>{{ $appointment->booking_reference }}</strong></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Service:</span>
                    <span class="detail-value">{{ $appointment->service_name }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Date:</span>
                    <span class="detail-value">{{ $appointment->appointment_date->format('l, F j, Y') }}</span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Time:</span>
                    <span class="detail-value">{{ $appointment->appointment_time }}</span>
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
                        <span class="status-badge status-{{ $appointment->status }}">{{ ucfirst($appointment->status) }}</span>
                    </span>
                </div>
            </div>
            
            @if($appointment->notes)
            <div style="background: #e7f3ff; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #0066cc;">Special Instructions:</h4>
                <p style="margin-bottom: 0;">{{ $appointment->notes }}</p>
            </div>
            @endif
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="{{ config('app.frontend_url') }}/booking-confirmation?ref={{ $appointment->booking_reference }}" class="btn">
                    View Booking Details
                </a>
            </div>
            
            <div style="background: #fff3cd; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #856404;">Important Reminders:</h4>
                <ul style="margin-bottom: 0; color: #856404;">
                    <li>Please arrive 10-15 minutes before your appointment</li>
                    <li>Bring a valid ID and your booking reference</li>
                    <li>To reschedule or cancel, please contact us directly</li>
                </ul>
            </div>
        </div>
        
        <div class="footer">
            <p><strong>{{ $appointment->tenant->name }}</strong></p>
            <p>Thank you for choosing our services!</p>
            <p style="font-size: 12px; margin-top: 20px;">
                This is an automated email. Please do not reply to this message.
            </p>
        </div>
    </div>
</body>
</html>
