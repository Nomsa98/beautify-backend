<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use App\Services\AuditTrailService;

class UserService
{

    /**
     * @return array
     */
    public function index(): array
    {
        $user = Auth::user();

        return [
            'id' => $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'email_verified_at' => $user->email_verified_at,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'tenant' => $user->tenant,
        ];
    }



    public function update(User $user, array $data): User
    {
        $original = $user->getOriginal();

        $user->fill([
            'name'       => $data['name'] ?? $user->name,
            'email'      => $data['email'] ?? $user->email,
            'tenant_id'  => $data['tenant_id'] ?? $user->tenant_id,
            'license_id' => $data['license_id'] ?? $user->license_id,
        ]);

        if (!empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        if (!empty($data['role'])) {
            $user->syncRoles([$data['role']]);
        }

//        $changes = [];
//        foreach ($user->getDirty() as $key => $value) {
//            $changes[$key] = ['from' => $original[$key] ?? null, 'to' => $value];
//        }
//
//        AuditLogger::log(
//            actionType: 'User Updated',
//            object: 'User',
//            objectId: $user->id,
//            changes: $changes,
//        );

        return $user;
    }

    public function delete(User $user): void
    {
        $user->delete();

//        AuditLogger::log(
//            actionType: 'User Deleted',
//            object: 'User',
//            objectId: $user->id,
//            description: 'User was deleted'
//        );
    }
}

