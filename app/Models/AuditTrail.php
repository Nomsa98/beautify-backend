<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditTrail extends Model
{
    protected $fillable = [
        'action_type',
        'action_outcome',
        'description',
        'changes',
        'created_by',
        'object',
        'object_id',
        'tenant_id',
        'url',
        'ip_address',
        'user_agent',
        'method',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    /**
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
