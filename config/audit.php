<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Audit Trail Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for the audit trail system.
    | You can enable/disable logging for different types of events and
    | customize the behavior of the audit trail system.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Enable Audit Logging
    |--------------------------------------------------------------------------
    |
    | Set this to false to completely disable audit logging across the system.
    | Useful for testing environments or when you need to temporarily disable
    | audit logging.
    |
    */
    'enabled' => env('AUDIT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Event Types to Log
    |--------------------------------------------------------------------------
    |
    | Configure which types of events should be logged. You can enable/disable
    | specific event types based on your requirements.
    |
    */
    'log_events' => [
        'model_created' => env('AUDIT_LOG_MODEL_CREATED', true),
        'model_updated' => env('AUDIT_LOG_MODEL_UPDATED', true),
        'model_deleted' => env('AUDIT_LOG_MODEL_DELETED', true),
        'model_restored' => env('AUDIT_LOG_MODEL_RESTORED', true),
        'model_force_deleted' => env('AUDIT_LOG_MODEL_FORCE_DELETED', true),
        'model_retrieved' => env('AUDIT_LOG_MODEL_RETRIEVED', false), // Can be very verbose
        'model_listed' => env('AUDIT_LOG_MODEL_LISTED', false), // Logs getAll operations
        'model_searched' => env('AUDIT_LOG_MODEL_SEARCHED', false), // Logs search operations
        'authentication' => env('AUDIT_LOG_AUTH', true),
        'system_events' => env('AUDIT_LOG_SYSTEM', true),
        'business_events' => env('AUDIT_LOG_BUSINESS', true),
        'relationships' => env('AUDIT_LOG_RELATIONSHIPS', true),
        'http_requests' => env('AUDIT_LOG_HTTP_REQUESTS', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Models to Exclude
    |--------------------------------------------------------------------------
    |
    | List of model class names that should be excluded from automatic
    | audit logging. Use full class names including namespace.
    |
    */
    'excluded_models' => [
        // 'App\Models\AuditTrail', // Don't audit the audit trail itself
        // 'App\Models\Session',
        // 'App\Models\PersonalAccessToken',
    ],

    /*
    |--------------------------------------------------------------------------
    | Global Excluded Attributes
    |--------------------------------------------------------------------------
    |
    | Attributes that should be excluded from audit logging across all models.
    | These will be merged with model-specific exclusions.
    |
    */
    'global_excluded_attributes' => [
        'password',
        'password_confirmation',
        'remember_token',
        'api_token',
        'secret',
        'key',
        'updated_at',
        'created_at',
        'deleted_at',
    ],

    /*
    |--------------------------------------------------------------------------
    | Global Masked Attributes
    |--------------------------------------------------------------------------
    |
    | Attributes that should be masked in audit logs across all models.
    | Values will be replaced with '***MASKED***'.
    |
    */
    'global_masked_attributes' => [
        'password',
        'password_confirmation',
        'remember_token',
        'api_token',
        'secret',
        'key',
        'ssn',
        'social_security_number',
        'credit_card',
        'bank_account',
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Request Logging
    |--------------------------------------------------------------------------
    |
    | Configuration for HTTP request/response logging when enabled.
    |
    */
    'http_logging' => [
        'enabled' => env('AUDIT_HTTP_LOGGING', false),
        'log_request_body' => env('AUDIT_LOG_REQUEST_BODY', false),
        'log_response_body' => env('AUDIT_LOG_RESPONSE_BODY', false),
        'excluded_routes' => [
            'api/health',
            'api/ping',
            '_debugbar/*',
            'telescope/*',
        ],
        'excluded_methods' => [
            'OPTIONS',
        ],
        'max_body_size' => 10240, // 10KB max body size to log
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention Policy
    |--------------------------------------------------------------------------
    |
    | Configure how long audit logs should be retained. Set to null to keep
    | logs indefinitely.
    |
    */
    'retention' => [
        'enabled' => env('AUDIT_RETENTION_ENABLED', false),
        'days' => env('AUDIT_RETENTION_DAYS', 365), // Keep for 1 year
        'cleanup_command' => env('AUDIT_CLEANUP_COMMAND', 'audit:cleanup'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Settings
    |--------------------------------------------------------------------------
    |
    | Settings to optimize performance of audit logging.
    |
    */
    'performance' => [
        'queue_logging' => env('AUDIT_QUEUE_LOGGING', false),
        'queue_connection' => env('AUDIT_QUEUE_CONNECTION', 'default'),
        'batch_size' => env('AUDIT_BATCH_SIZE', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Settings
    |--------------------------------------------------------------------------
    |
    | Security-related configuration for audit logging.
    |
    */
    'security' => [
        'hash_sensitive_data' => env('AUDIT_HASH_SENSITIVE', true),
        'encrypt_changes' => env('AUDIT_ENCRYPT_CHANGES', false),
        'anonymize_ip' => env('AUDIT_ANONYMIZE_IP', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Formatters
    |--------------------------------------------------------------------------
    |
    | Custom formatters for specific data types in audit logs.
    |
    */
    'formatters' => [
        'datetime' => 'Y-m-d H:i:s',
        'money' => '%.2f',
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification Settings
    |--------------------------------------------------------------------------
    |
    | Configure notifications for critical audit events.
    |
    */
    'notifications' => [
        'enabled' => env('AUDIT_NOTIFICATIONS_ENABLED', false),
        'channels' => ['mail', 'slack'],
        'critical_events' => [
            'force_delete',
            'bulk_delete',
            'admin_login',
            'permission_change',
        ],
    ],
];
