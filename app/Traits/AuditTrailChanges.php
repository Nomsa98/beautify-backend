<?php

namespace App\Traits;

use App\Services\AuditTrailService;
use Illuminate\Database\Eloquent\Model;

trait AuditTrailChanges
{
    /**
     * @var array Temporary storage for audit changes (not a database column)
     */
    protected array $tempAuditChanges = [];

    /**
     * @var string[]
     */
    protected array $auditExclude = [
        'updated_at',
        'created_at',
        'deleted_at',
        'remember_token',
        'password',
        'password_confirmation',
    ];

    /**
     * @var string[]
     */
    protected array $auditMasked = [
        'password',
        'password_confirmation',
        'remember_token',
        'api_token',
        'secret',
        'key',
    ];

    /**
     * @var array
     */
    protected array $auditLabels = [];

    public static function bootAuditTrailChanges(): void
    {
        static::retrieved(function ($model) {
            if (config('audit.log_events.model_retrieved', true)) {
                // Only log if explicitly enabled to avoid excessive logging
                AuditTrailService::log(
                    actionType: class_basename($model) . ' Retrieved',
                    actionOutcome: 'success',
                    changes: ['retrieved' => [
                        'id' => $model->getKey(),
                        'accessed_attributes' => array_keys($model->getAuditableAttributes())
                    ]],
                    description: 'Record retrieved/viewed',
                    metadata: ['access_type' => 'single_record'],
                    model: $model
                );
            }
        });

        // Log model creation
        static::created(function ($model) {
            $attributes = $model->getAuditableAttributes();

            AuditTrailService::log(
                actionType: class_basename($model) . ' Created',
                actionOutcome: 'success',
                changes: ['created' => $attributes],
                description: 'Record created with ' . count($attributes) . ' attributes',
                model: $model
            );
        });

        // Log model updates (before the update happens)
        static::updating(function ($model) {
            $changes = [];
            $dirty = $model->getDirty();

            foreach ($dirty as $attribute => $newValue) {
                if ($model->shouldAuditAttribute($attribute)) {
                    $original = $model->getOriginal($attribute);

                    // Skip if values are actually the same
                    if ($original === $newValue) {
                        continue;
                    }

                    $changes[$attribute] = [
                        'from' => $model->maskSensitiveValue($attribute, $original),
                        'to' => $model->maskSensitiveValue($attribute, $newValue),
                        'label' => $model->getAttributeLabel($attribute)
                    ];
                }
            }

            if (!empty($changes)) {
                // Store changes in temporary property (not saved to database)
                $model->tempAuditChanges = $changes;

                AuditTrailService::log(
                    actionType: class_basename($model) . ' Updated',
                    changes: $changes,
                    description: 'Updated ' . count($changes) . ' attribute(s)',
                    model: $model
                );
            }
        });

        // Log successful updates
        static::updated(function ($model) {
            // Additional logging after successful update if needed
            if (property_exists($model, 'tempAuditChanges') && !empty($model->tempAuditChanges)) {
                // Could add post-update validation or additional context here
                $model->tempAuditChanges = []; // Clear after use
            }
        });

        // Log model deletion
        static::deleted(function ($model) {
            $attributes = $model->getAuditableAttributes();

            AuditTrailService::log(
                actionType: class_basename($model) . ' Deleted',
                changes: ['deleted' => $attributes],
                description: 'Record deleted',
                model: $model
            );
        });

        // Log model restoration (if using soft deletes)
//        static::restored(function ($model) {
//            AuditTrailService::log(
//                actionType: class_basename($model) . ' Restored',
//                changes: ['restored' => $model->getAuditableAttributes()],
//                description: 'Record restored from soft delete',
//                model: $model
//            );
//        });

        // Log force deletion (if using soft deletes)
//        static::forceDeleted(function ($model) {
//            AuditTrailService::log(
//                actionType: class_basename($model) . ' Force Deleted',
//                changes: ['force_deleted' => $model->getOriginal()],
//                description: 'Record permanently deleted',
//                object: class_basename($model),
//                objectId: $model->getKey()
//            );
//        });
    }

    /**
     * Get auditable attributes (excluding sensitive/irrelevant ones)
     */
    public function getAuditableAttributes(): array
    {
        $attributes = $this->getAttributes();
        $excluded = array_merge(
            $this->auditExclude,
            $this->getHidden(),
            property_exists($this, 'auditExclude') ? $this->auditExclude : []
        );

        return array_filter($attributes, function ($key) use ($excluded) {
            return !in_array($key, $excluded);
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Check if an attribute should be audited
     */
    public function shouldAuditAttribute(string $attribute): bool
    {
        $excluded = array_merge(
            $this->auditExclude,
            $this->getHidden(),
            property_exists($this, 'auditExclude') ? $this->auditExclude : []
        );

        return !in_array($attribute, $excluded);
    }

    /**
     * Mask sensitive values for audit logging
     */
    public function maskSensitiveValue(string $attribute, $value)
    {
        $masked = array_merge(
            $this->auditMasked,
            property_exists($this, 'auditMasked') ? $this->auditMasked : []
        );

        if (in_array($attribute, $masked)) {
            return is_null($value) ? null : '***MASKED***';
        }

        return $value;
    }

    /**
     * Get human-readable label for attribute
     */
    public function getAttributeLabel(string $attribute): string
    {
        $labels = array_merge(
            $this->auditLabels,
            property_exists($this, 'auditLabels') ? $this->auditLabels : []
        );

        return $labels[$attribute] ?? ucwords(str_replace('_', ' ', $attribute));
    }

    /**
     * Log custom business events for this model
     */
    public function auditLog(string $event, array $context = [], ?string $description = null): void
    {
        AuditTrailService::business(
            event: $event,
            context: array_merge($context, ['model_data' => $this->getAuditableAttributes()]),
            model: $this
        );
    }

    /**
     * Log relationship changes
     */
    public function auditRelationship(string $action, Model $related, string $relationshipName, array $pivotData = []): void
    {
        AuditTrailService::relationship($action, $this, $related, $relationshipName, $pivotData);
    }

    /**
     * Get display name for audit logs (override in models as needed)
     */
    public function getDisplayName(): string
    {
        if (method_exists($this, 'getNameAttribute') && !is_null($this->name)) {
            return $this->name;
        }

        if (method_exists($this, 'getTitleAttribute') && !is_null($this->title)) {
            return $this->title;
        }

        if (method_exists($this, 'getEmailAttribute') && !is_null($this->email)) {
            return $this->email;
        }

        return class_basename($this) . ' #' . $this->getKey();
    }

    /**
     * Log when a record is viewed/accessed
     */
    public function auditView(array $context = []): void
    {
        if (config('audit.log_events.model_retrieved', true)) {
            AuditTrailService::log(
                actionType: class_basename($this) . ' Viewed',
                changes: array_merge([
                    'viewed' => [
                        'id' => $this->getKey(),
                        'display_name' => $this->getDisplayName(),
                        'accessed_at' => now()->toISOString()
                    ]
                ], $context),
                description: 'Record manually logged as viewed',
                metadata: ['access_type' => 'manual_view'],
                model: $this
            );
        }
    }

    /**
     * Log bulk operations (static method for class-level operations)
     */
    public static function auditBulkOperation(string $operation, array $context = [], ?array $affectedIds = null): void
    {
        $modelClass = get_called_class();
        $modelName = class_basename($modelClass);

        AuditTrailService::log(
            actionType: "{$modelName} Bulk {$operation}",
            changes: array_merge([
                'operation' => $operation,
                'affected_count' => $affectedIds ? count($affectedIds) : null,
                'affected_ids' => $affectedIds,
                'executed_at' => now()->toISOString()
            ], $context),
            description: "Bulk {$operation} operation on {$modelName} records",
            object: $modelName,
            metadata: ['operation_type' => 'bulk']
        );
    }

    /**
     * Log data export/download events
     */
    public static function auditExport(string $format, array $filters = [], ?int $recordCount = null): void
    {
        $modelClass = get_called_class();
        $modelName = class_basename($modelClass);

        AuditTrailService::business(
            "Data Export: {$modelName}",
            [
                'export_format' => $format,
                'filters_applied' => $filters,
                'record_count' => $recordCount,
                'exported_at' => now()->toISOString(),
                'exported_by' => auth()->user()?->name ?? 'System'
            ]
        );
    }

    /**
     * Log search/query operations
     */
    public static function auditSearch(array $searchCriteria, int $resultCount, array $context = []): void
    {
        $modelClass = get_called_class();
        $modelName = class_basename($modelClass);

        if (config('audit.log_events.model_searched', true)) {
            AuditTrailService::log(
                actionType: "{$modelName} Search",
                changes: array_merge([
                    'search_criteria' => $searchCriteria,
                    'result_count' => $resultCount,
                    'searched_at' => now()->toISOString()
                ], $context),
                description: "Search performed on {$modelName} with {$resultCount} results",
                object: $modelName,
                metadata: ['operation_type' => 'search']
            );
        }
    }

    /**
     * Log list/index operations (getAll)
     */
    public static function auditList(int $recordCount, array $filters = [], array $context = []): void
    {
        $modelClass = get_called_class();
        $modelName = class_basename($modelClass);

        if (config('audit.log_events.model_listed', true)) {
            AuditTrailService::log(
                actionType: "{$modelName} Listed",
                changes: array_merge([
                    'record_count' => $recordCount,
                    'filters' => $filters,
                    'listed_at' => now()->toISOString(),
                    'page_size' => request()->get('per_page', 'all')
                ], $context),
                description: "Listed {$recordCount} {$modelName} records",
                object: $modelName,
                metadata: ['operation_type' => 'list']
            );
        }
    }
}
