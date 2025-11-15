<?php

namespace App\Service;

use Illuminate\Support\Facades\DB;

class LicenseService
{
    public function assignLicenseToUser(User $user, License $license)
    {
        $tenant = $user->tenant;

        $allocation = TenantLicenseAllocation::where('tenant_id', $tenant->id)
            ->where('license_id', $license->id)
            ->first();

        $currentAssignedCount = DB::table('user_license_assignments')
            ->where('license_id', $license->id)
            ->join('users', 'user_license_assignments.user_id', '=', 'users.id')
            ->where('users.tenant_id', $tenant->id)
            ->count();

        if ($currentAssignedCount >= $allocation->allocated_seats) {
            throw new \Exception("License limit reached. Purchase more seats.");
        }

        DB::table('user_license_assignments')->updateOrInsert([
            'user_id' => $user->id,
            'license_id' => $license->id
        ]);
    }

    //free a seat from a user

//DB::table('user_license_assignments')
//->where('user_id', $user->id)
//->delete();


}
