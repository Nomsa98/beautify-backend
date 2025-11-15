<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TenantLicenseAllocation extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    /**
     * @var string[]
     */
    protected $fillable = [
        'tenant_id',
        'license_id',
        'allocated_seats',
    ];
}
