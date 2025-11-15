<?php

namespace App\Traits;

use App\Roles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    /**
     * @return void
     */
    public static function bootBelongsToTenant(): void
    {
        static::creating(function (Model $model) {
            if (auth()->check() && empty($model->tenant_id) && static::shouldApplyTenantScope()) {
                $model->tenant_id = auth()->user()->tenant_id;
            }
        });

        // Temporarily disabled to prevent memory issues
        // static::addGlobalScope('tenant_id', function (Builder $builder) {
        //     if (auth()->check() && static::shouldApplyTenantScope()) {
        //         $builder->where(
        //             $builder->getModel()->getTable() . '.tenant_id',
        //             auth()->user()->tenant_id
        //         );
        //     }
        // });
    }

    /**
     * @param Builder $query
     * @return Builder
     */
    public function scopeTenant(Builder $query): Builder
    {
        return $query->where('tenant_id', auth()->user()->tenant_id);
    }

    /**
     * @return bool
     */
    protected static function shouldApplyTenantScope(): bool
    {
        $user = auth()->user();
        return $user && !$user->hasAnyRole([Roles::SUPER_ADMIN, Roles::IT_SUPPORT]);
    }
}
