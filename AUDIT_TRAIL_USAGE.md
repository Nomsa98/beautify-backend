# Comprehensive Audit Trail System - Usage Guide

This guide explains how to use the enhanced audit trail system in your salon management application.

## Overview

The audit trail system provides 100% comprehensive logging of all activities in your application, including:
- Model changes (create, update, delete, restore)
- Authentication events
- System events
- Business logic events
- Relationship changes
- HTTP requests/responses
- Custom events

## Quick Setup

### 1. Add the Trait to Your Models

```php
<?php

namespace App\Models;

use App\Traits\AuditTrailChanges;use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use AuditTrailChanges;
    
    // Optional: Customize audit behavior
    protected $auditExclude = ['internal_notes']; // Additional fields to exclude
    protected $auditMasked = ['phone']; // Additional fields to mask
    protected $auditLabels = [
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
    ];
}
```

### 2. Register the Middleware (Optional)

Add to `app/Http/Kernel.php` for HTTP request logging:

```php
protected $middleware = [
    // ... other middleware
    \App\Http\Middleware\AuditTrailMiddleware::class,
];
```

### 3. Configure Environment Variables

Add to your `.env` file:

```env
# Basic audit settings
AUDIT_ENABLED=true
AUDIT_LOG_MODEL_CREATED=true
AUDIT_LOG_MODEL_UPDATED=true
AUDIT_LOG_MODEL_DELETED=true

# HTTP request logging (optional)
AUDIT_HTTP_LOGGING=false
AUDIT_LOG_REQUEST_BODY=false
AUDIT_LOG_RESPONSE_BODY=false
```

## Usage Examples

### Automatic Model Logging

Once you add the `AuditTrailChanges` trait to your models, all changes are automatically logged:

```php
// This will automatically log the creation
$customer = Customer::create([
    'name' => 'John Doe',
    'email' => 'john@example.com',
    'phone' => '555-1234'
]);

// This will automatically log the update with before/after values
$customer->update(['name' => 'Jane Doe']);

// This will automatically log the deletion
$customer->delete();
```

### View/Read Operation Logging

```php
// Automatic logging when models are retrieved (if enabled)
$customer = Customer::find(1); // Automatically logs retrieval

// Manual view logging
$customer->auditView([
    'viewed_from' => 'customer_profile_page',
    'view_reason' => 'customer_inquiry'
]);

// Log list/getAll operations
$customers = Customer::all();
Customer::auditList($customers->count(), [
    'filters' => request()->only(['status', 'created_at']),
    'sort_by' => 'name'
]);

// Log search operations
$searchResults = Customer::where('name', 'like', '%John%')->get();
Customer::auditSearch(
    ['name' => 'John'],
    $searchResults->count(),
    ['search_type' => 'partial_name_match']
);

// Log data exports
Customer::auditExport('csv', [
    'date_range' => '2024-01-01 to 2024-12-31',
    'status' => 'active'
], 150);

// Log bulk operations
$affectedIds = [1, 2, 3, 4, 5];
Customer::auditBulkOperation('status_update', [
    'new_status' => 'inactive',
    'reason' => 'bulk_deactivation'
], $affectedIds);
```

### Manual Business Event Logging

```php
// Log custom business events
$appointment = Appointment::find(1);
$appointment->auditLog('Appointment Confirmed', [
    'confirmation_method' => 'email',
    'confirmed_by' => auth()->user()->name,
    'notes' => 'Customer requested reminder'
]);

// Log using the service directly
AuditTrailService::business('Payment Processed', [
    'amount' => 150.00,
    'payment_method' => 'credit_card',
    'transaction_id' => 'txn_123456'
], $appointment);
```

### Authentication Event Logging

```php
// In your authentication logic
AuditTrailService::auth('Login Successful', $user, [
    'login_method' => 'email',
    'two_factor_used' => false
]);

AuditTrailService::auth('Login Failed', null, [
    'email' => $request->email,
    'reason' => 'invalid_credentials',
    'ip_address' => $request->ip()
]);
```

### System Event Logging

```php
// Log system events
AuditTrailService::system('Database Backup Completed', [
    'backup_size' => '2.5GB',
    'duration' => '5 minutes',
    'location' => 's3://backups/salon-db-2024-01-15.sql'
]);

AuditTrailService::system('Maintenance Mode Enabled', [
    'enabled_by' => auth()->user()->name,
    'reason' => 'System update',
    'estimated_duration' => '30 minutes'
]);
```

### Relationship Logging

```php
// When associating models
$customer = Customer::find(1);
$appointment = Appointment::find(1);

// Log the relationship change
$customer->auditRelationship('attached', $appointment, 'appointments');

// For many-to-many with pivot data
$service = Service::find(1);
$appointment->services()->attach($service->id, ['price' => 75.00, 'duration' => 60]);
$appointment->auditRelationship('attached', $service, 'services', ['price' => 75.00, 'duration' => 60]);
```

### Error and Failure Logging

```php
try {
    $payment = PaymentProcessor::charge($amount, $card);
} catch (PaymentException $e) {
    AuditTrailService::failed(
        'Payment Processing Failed',
        'Credit card was declined',
        [
            'amount' => $amount,
            'card_last_four' => substr($card, -4),
            'error_code' => $e->getCode()
        ],
        'Payment',
        null,
        $e // Include the exception for detailed logging
    );
}
```

### Batch Logging

```php
// For bulk operations
$events = [];
foreach ($customers as $customer) {
    $events[] = [
        'action_type' => 'Customer Imported',
        'changes' => $customer->toArray(),
        'object' => 'Customer',
        'object_id' => $customer->id,
        'metadata' => ['import_batch' => $batchId]
    ];
}

AuditTrailService::batch($events);
```

## Model Customization

### Excluding Sensitive Fields

```php
class User extends Model
{
    use AuditTrailChanges;
    
    // These fields won't be logged at all
    protected $auditExclude = [
        'password',
        'remember_token',
        'internal_notes',
        'temp_data'
    ];
    
    // These fields will be logged but values will be masked
    protected $auditMasked = [
        'ssn',
        'credit_card_number',
        'bank_account'
    ];
}
```

### Custom Display Names

```php
class Appointment extends Model
{
    use AuditTrailChanges;
    
    protected $auditLabels = [
        'scheduled_at' => 'Appointment Date',
        'customer_id' => 'Customer',
        'service_id' => 'Service',
        'staff_id' => 'Staff Member'
    ];
    
    // Override the display name for audit logs
    public function getDisplayName(): string
    {
        return "Appointment #{$this->id} - {$this->customer->name}";
    }
}
```

## Configuration Options

### Environment Variables

```env
# Enable/disable audit logging
AUDIT_ENABLED=true

# Model event logging
AUDIT_LOG_MODEL_CREATED=true
AUDIT_LOG_MODEL_UPDATED=true
AUDIT_LOG_MODEL_DELETED=true
AUDIT_LOG_MODEL_RESTORED=true
AUDIT_LOG_MODEL_FORCE_DELETED=true

# View/Read operation logging (can be verbose)
AUDIT_LOG_MODEL_RETRIEVED=false  # Logs every find() operation
AUDIT_LOG_MODEL_LISTED=false     # Logs getAll/index operations
AUDIT_LOG_MODEL_SEARCHED=false   # Logs search operations

# Event type logging
AUDIT_LOG_AUTH=true
AUDIT_LOG_SYSTEM=true
AUDIT_LOG_BUSINESS=true
AUDIT_LOG_RELATIONSHIPS=true

# HTTP request logging
AUDIT_HTTP_LOGGING=false
AUDIT_LOG_REQUEST_BODY=false
AUDIT_LOG_RESPONSE_BODY=false

# Performance settings
AUDIT_QUEUE_LOGGING=false
AUDIT_BATCH_SIZE=100

# Security settings
AUDIT_HASH_SENSITIVE=true
AUDIT_ENCRYPT_CHANGES=false
AUDIT_ANONYMIZE_IP=false

# Retention
AUDIT_RETENTION_ENABLED=false
AUDIT_RETENTION_DAYS=365
```

## Querying Audit Logs

```php
// Get all audit logs for a specific model
$customerAudits = AuditTrail::where('object', 'Customer')
    ->where('object_id', $customer->id)
    ->orderBy('created_at', 'desc')
    ->get();

// Get audit logs by action type
$creationLogs = AuditTrail::where('action_type', 'LIKE', '%Created')
    ->get();

// Get failed operations
$failures = AuditTrail::where('action_outcome', 'failed')
    ->with('user')
    ->get();

// Get logs for a specific user
$userActions = AuditTrail::where('created_by', $userId)
    ->orderBy('created_at', 'desc')
    ->paginate(50);

// Get logs within a date range
$recentLogs = AuditTrail::whereBetween('created_at', [
    now()->subDays(7),
    now()
])->get();
```

## Best Practices

### 1. Use Descriptive Action Types
```php
// Good
AuditTrailService::business('Appointment Rescheduled', $context);

// Better
AuditTrailService::business('Appointment Rescheduled by Customer Request', $context);
```

### 2. Include Relevant Context
```php
AuditTrailService::business('Service Price Updated', [
    'old_price' => $oldPrice,
    'new_price' => $newPrice,
    'reason' => 'Seasonal promotion',
    'effective_date' => $effectiveDate,
    'updated_by' => auth()->user()->name
], $service);
```

### 3. Log Business-Critical Events
```php
// Always log important business events
$appointment->auditLog('No Show Recorded', [
    'scheduled_time' => $appointment->scheduled_at,
    'recorded_by' => auth()->user()->name,
    'customer_notified' => true
]);
```

### 4. Use Appropriate Log Levels
```php
// Use 'failed' outcome for actual failures
AuditTrailService::failed('Email Send Failed', $error, $context);

// Use 'success' for normal operations (default)
AuditTrailService::business('Email Sent Successfully', $context);
```

## Security Considerations

1. **Sensitive Data**: The system automatically masks sensitive fields like passwords and tokens
2. **IP Anonymization**: Enable `AUDIT_ANONYMIZE_IP=true` for GDPR compliance
3. **Data Encryption**: Enable `AUDIT_ENCRYPT_CHANGES=true` for additional security
4. **Access Control**: Implement proper authorization for viewing audit logs
5. **Retention Policy**: Configure appropriate retention periods for compliance

## Performance Tips

1. **Queue Logging**: Enable `AUDIT_QUEUE_LOGGING=true` for high-traffic applications
2. **Selective Logging**: Disable unnecessary event types in production
3. **Batch Operations**: Use `AuditTrailService::batch()` for bulk operations
4. **Index Optimization**: Add database indexes on frequently queried columns

## Troubleshooting

### Audit Logs Not Appearing
1. Check `AUDIT_ENABLED=true` in `.env`
2. Verify the model uses the `AuditTrailChanges` trait
3. Check if the model is in the excluded models list
4. Verify database permissions

### Performance Issues
1. Enable queue logging: `AUDIT_QUEUE_LOGGING=true`
2. Reduce logged data by excluding unnecessary fields
3. Implement log retention policies
4. Consider database indexing

### Missing Context Data
1. Ensure you're passing the `$model` parameter when available
2. Use the `metadata` parameter for additional context
3. Check if sensitive data is being masked unintentionally

This comprehensive audit trail system ensures 100% logging coverage while remaining flexible and performant for your salon management application.
