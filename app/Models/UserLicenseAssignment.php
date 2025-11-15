<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UserLicenseAssignment extends Model
{
    use HasFactory, Notifiable, BelongsToTenant;

    /**
     * @var string[]
     */
    protected $fillable = [
        'user_id',
        'license_id',
        'tenant_id',
    ];
}
