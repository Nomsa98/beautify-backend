<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Appointment Status Update</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa; }
        .container { max-width: 600px; margin: 0 auto; background: white; }
        .header { background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; padding: 30px; text-align: center; }
        .content { padding: 30px; }
        .status-update { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center; }
        .status-badge { display: inline-block; padding: 8px 16px; border-radius: 20px; font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 5px; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1edff; color: #0c5460; }
        .status-completed { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .booking-details { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .detail-row { display: flex; justify-content: space-between; margin: 10px 0; padding: 8px 0; border-bottom: 1px solid #e9ecef; }
        .detail-label { font-weight: bold; color: #6c757d; }
        .detail-value { color: #212529; }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 14px; color: #6c757d; }
        .btn { display: inline-block; padding: 12px 24px; background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%); color: white; text-decoration: none; border-radius: 6px; font-weight: bold; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Appointment Status Update</h1>
            <p>Your appointment status has been updated</p>
        </div>
        
        <div class="content">
            <p>Dear {{ $appointment->user->name }},</p>
            
            <p>We're writing to inform you that your appointment with <strong>{{ $appointment->tenant->name }}</strong> has been updated.</p>
            
            <div class="status-update">
                <h3 style="margin-top: 0; color: #ec4899;">Status Change</h3>
                <div>
                    <span class="status-badge status-{{ $oldStatus }}">{{ ucfirst($oldStatus) }}</span>
                    <span style="font-size: 18px; margin: 0 10px;">→</span>
                    <span class="status-badge status-{{ $appointment->status }}">{{ ucfirst($appointment->status) }}</span>
                </div>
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
                    <span class="detail-label">Date & Time:</span>
                    <span class="detail-value">{{ $appointment->appointment_date->format('l, F j, Y') }} at {{ $appointment->appointment_time }}</span>
                </div>
            </div>
            
            @if($appointment->status === 'confirmed')
            <div style="background: #d1edff; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #0066cc;">Your appointment is confirmed!</h4>
                <p style="margin-bottom: 0;">We look forward to seeing you. Please arrive 10-15 minutes early.</p>
            </div>
            @elseif($appointment->status === 'cancelled')
            <div style="background: #f8d7da; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #721c24;">Appointment Cancelled</h4>
                <p style="margin-bottom: 0;">Your appointment has been cancelled. Please contact us if you'd like to reschedule.</p>
            </div>
            @elseif($appointment->status === 'completed')
            <div style="background: #d4edda; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <h4 style="margin-top: 0; color: #155724;">Thank you for visiting us!</h4>
                <p style="margin-bottom: 0;">We hope you enjoyed your service. We'd love to see you again soon!</p>
            </div>
            @endif
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="{{ config('app.frontend_url') }}/booking-confirmation?ref={{ $appointment->booking_reference }}" class="btn">
                    View Full Details
                </a>
            </div>
        </div>
        
        <div class="footer">
            <p><strong>{{ $appointment->tenant->name }}</strong></p>
            <p>If you have any questions, please don't hesitate to contact us.</p>
            <p style="font-size: 12px; margin-top: 20px;">
                This is an automated email. Please do not reply to this message.
            </p>
        </div>
    </div>
</body>
</html>
