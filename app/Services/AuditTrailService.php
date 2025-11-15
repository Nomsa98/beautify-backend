<?php

namespace App\Services;

use App\Models\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Exception;
use Throwable;

class AuditTrailService
{
    /**
     * Main logging method with comprehensive data capture
     */
    public static function log(
        string $actionType,
        string $actionOutcome = 'success',
        array $changes = [],
        ?string $description = null,
        ?string $object = null,
        ?int $objectId = null,
        array $metadata = [],
        ?Model $model = null
    ): void {
        try {
            $user = Auth::user();
            $tenantId = $user?->tenant_id;

            // Auto-detect object and ID from model if provided
            if ($model) {
                $object = $object ?? class_basename($model);
                $objectId = $objectId ?? $model->getKey();
            }

            // Generate human-readable description
            $humanDescription = $description ?? self::generateDescription($actionType, $changes, $object);

            // Capture comprehensive context
            $contextData = self::captureContext($metadata);

            AuditTrail::create([
                'action_type'   => $actionType,
                'action_outcome'=> $actionOutcome,
                'description'   => $humanDescription,
                'changes'       => array_merge($changes, $contextData),
                'created_by'    => $user?->id,
                'object'        => $object,
                'object_id'     => $objectId,
                'tenant_id'     => $tenantId,
                'url'           => Request::fullUrl(),
                'ip_address'    => Request::ip(),
                'user_agent'    => Request::userAgent(),
                'method'        => app()->runningInConsole() ? 'CLI' : Request::method(),
            ]);
        } catch (Throwable $e) {
            // Fail silently to prevent audit logging from breaking the application
            report($e);
        }
    }

    /**
     * Log failed operations with detailed error context
     */
    public static function failed(
        string $actionType,
        string $failureReason,
        array $context = [],
        ?string $object = null,
        ?int $objectId = null,
        ?Throwable $exception = null
    ): void {
        $errorContext = $context;
        
        if ($exception) {
            $errorContext['exception'] = [
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ];
        }

        self::log(
            actionType: $actionType,
            actionOutcome: 'failed',
            changes: $errorContext,
            description: $failureReason,
            object: $object,
            objectId: $objectId
        );
    }

    /**
     * Log authentication events
     */
    public static function auth(string $event, ?Model $user = null, array $context = []): void
    {
        self::log(
            actionType: "Auth: {$event}",
            changes: $context,
            description: "Authentication event: {$event}",
            object: 'User',
            objectId: $user?->getKey(),
            model: $user
        );
    }

    /**
     * Log system events
     */
    public static function system(string $event, array $context = []): void
    {
        self::log(
            actionType: "System: {$event}",
            changes: $context,
            description: "System event: {$event}",
            object: 'System'
        );
    }

    /**
     * Log custom business events
     */
    public static function business(string $event, array $context = [], ?Model $model = null): void
    {
        self::log(
            actionType: "Business: {$event}",
            changes: $context,
            description: "Business event: {$event}",
            object: $model ? class_basename($model) : null,
            objectId: $model?->getKey(),
            model: $model
        );
    }

    /**
     * Log relationship changes (when models are associated/dissociated)
     */
    public static function relationship(
        string $action,
        Model $parent,
        Model $related,
        string $relationshipName,
        array $pivotData = []
    ): void {
        $context = [
            'parent' => [
                'type' => class_basename($parent),
                'id' => $parent->getKey(),
                'display' => method_exists($parent, 'getDisplayName') ? $parent->getDisplayName() : $parent->getKey()
            ],
            'related' => [
                'type' => class_basename($related),
                'id' => $related->getKey(),
                'display' => method_exists($related, 'getDisplayName') ? $related->getDisplayName() : $related->getKey()
            ],
            'relationship' => $relationshipName,
            'pivot_data' => $pivotData
        ];

        self::log(
            actionType: "Relationship {$action}",
            changes: $context,
            description: "{$action} relationship: {$relationshipName} between {$context['parent']['type']} and {$context['related']['type']}",
            object: class_basename($parent),
            objectId: $parent->getKey()
        );
    }

    /**
     * Generate human-readable description from changes
     */
    private static function generateDescription(string $actionType, array $changes, ?string $object): string
    {
        if (empty($changes)) {
            return $actionType . ($object ? " on {$object}" : '');
        }

        $descriptions = [];
        foreach ($changes as $field => $change) {
            if (is_array($change) && isset($change['from'], $change['to'])) {
                $from = self::formatValue($change['from']);
                $to = self::formatValue($change['to']);
                $descriptions[] = "Changed `{$field}` from {$from} to {$to}";
            } elseif (!is_array($change)) {
                $descriptions[] = "Set `{$field}` to " . self::formatValue($change);
            }
        }

        return implode('; ', $descriptions);
    }

    /**
     * Format values for human-readable display
     */
    private static function formatValue($value): string
    {
        if (is_null($value)) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_string($value)) {
            return "`{$value}`";
        }
        if (is_array($value)) {
            return '[' . implode(', ', array_map([self::class, 'formatValue'], $value)) . ']';
        }
        return (string) $value;
    }

    /**
     * Capture comprehensive context data
     */
    private static function captureContext(array $metadata = []): array
    {
        $context = [
            'timestamp' => now()->toISOString(),
            'session_id' => session()->getId(),
            'request_id' => Str::uuid()->toString(),
        ];

        // Add request data if available
        if (!app()->runningInConsole()) {
            $context['request_data'] = [
                'query' => request()->query(),
                'headers' => self::sanitizeHeaders(request()->headers->all()),
            ];
        }

        // Add custom metadata
        if (!empty($metadata)) {
            $context['metadata'] = $metadata;
        }

        return $context;
    }

    /**
     * Sanitize headers to remove sensitive information
     */
    private static function sanitizeHeaders(array $headers): array
    {
        $sensitiveHeaders = ['authorization', 'cookie', 'x-api-key', 'x-auth-token'];
        
        foreach ($sensitiveHeaders as $header) {
            if (isset($headers[$header])) {
                $headers[$header] = ['***REDACTED***'];
            }
        }

        return $headers;
    }

    /**
     * Batch log multiple events (useful for bulk operations)
     */
    public static function batch(array $events): void
    {
        foreach ($events as $event) {
            self::log(
                actionType: $event['action_type'] ?? 'Batch Operation',
                actionOutcome: $event['outcome'] ?? 'success',
                changes: $event['changes'] ?? [],
                description: $event['description'] ?? null,
                object: $event['object'] ?? null,
                objectId: $event['object_id'] ?? null,
                metadata: $event['metadata'] ?? []
            );
        }
    }
}
