<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Appointment Reminder</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa; }
        .container { max-width: 600px; margin: 0 auto; background: white; }
        .header { background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; padding: 30px; text-align: center; }
        .content { padding: 30px; }
        .reminder-box { background: #fff3cd; border-left: 4px solid #ffc107; padding: 20px; margin: 20px 0; }
        .booking-details { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .detail-row { display: flex; justify-content: space-between; margin: 10px 0; padding: 8px 0; border-bottom: 1px solid #e9ecef; }
        .detail-label { font-weight: bold; color: #6c757d; }
        .detail-value { color: #212529; }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 14px; color: #6c757d; }
        .btn { display: inline-block; padding: 12px 24px; background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; text-decoration: none; border-radius: 6px; font-weight: bold; margin: 10px 5px; }
        .btn-secondary { background: #6c757d; }
        .countdown { font-size: 24px; font-weight: bold; color: #ec4899; text-align: center; margin: 20px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>⏰ Appointment Reminder</h1>
            <p>Don't forget about your upcoming appointment!</p>
        </div>
        
        <div class="content">
            <p>Dear {{ $appointment->user->name }},</p>
            
            <div class="reminder-box">
                <h3 style="margin-top: 0; color: #856404;">🗓️ Tomorrow's Appointment</h3>
                <p style="margin-bottom: 0; font-size: 16px;">
                    You have an appointment scheduled for <strong>{{ $appointment->appointment_date->format('l, F j, Y') }}</strong> 
                    at <strong>{{ $appointment->appointment_time }}</strong> with <strong>{{ $appointment->tenant->name }}</strong>.
                </p>
            </div>
            
            <div class="countdown">
                Less than 24 hours to go! 🎉
            </div>
            
            <div class="booking-details">
                <h3 style="margin-top: 0; color: #ec4899;">Appointment Details</h3>
                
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
            </div>
            
            <div style="background: #e7f3ff; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #0066cc;">📋 Preparation Checklist:</h4>
                <ul style="margin-bottom: 0; color: #0066cc;">
                    <li>✅ Arrive 10-15 minutes early</li>
                    <li>✅ Bring a valid ID</li>
                    <li>✅ Have your booking reference ready</li>
                    <li>✅ Wear comfortable clothing</li>
                </ul>
            </div>
            
            @if($appointment->notes)
            <div style="background: #f0f9ff; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #0369a1;">💬 Special Instructions:</h4>
                <p style="margin-bottom: 0;">{{ $appointment->notes }}</p>
            </div>
            @endif
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="{{ config('app.frontend_url') }}/booking-confirmation?ref={{ $appointment->booking_reference }}" class="btn">
                    View Details
                </a>
                <a href="tel:{{ $appointment->tenant->phone ?? '+27123456789' }}" class="btn btn-secondary">
                    Call Salon
                </a>
            </div>
            
            <div style="background: #fef3c7; padding: 15px; border-radius: 6px; margin: 20px 0; text-align: center;">
                <p style="margin: 0; color: #92400e; font-weight: bold;">
                    Need to reschedule or cancel? Please contact us as soon as possible.
                </p>
            </div>
        </div>
        
        <div class="footer">
            <p><strong>{{ $appointment->tenant->name }}</strong></p>
            <p>We can't wait to see you tomorrow! 💄✨</p>
            <p style="font-size: 12px; margin-top: 20px;">
                This is an automated reminder. Please do not reply to this message.
            </p>
        </div>
    </div>
</body>
</html>
