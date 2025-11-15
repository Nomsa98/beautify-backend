<?php

namespace App\Service;

use App\Models\License;
use App\Models\Tenant;
use App\Models\TenantLicenseAllocation;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantService
{
    /**
     * @return Factory|View|Application|object
     */
    public function index()
    {
        $pending = Tenant::where('status', 'pending')->with('licenseRequests')->get();
        return view('admin.tenant_approvals.index', compact('pending'));
    }

    /**
     * @param Request $request
     * @param Tenant $tenant
     * @return RedirectResponse
     */
    public function approve(Request $request, Tenant $tenant): RedirectResponse
    {
        $licenseRequest = $tenant->licenseRequests()->where('status', 'pending')->first();

        if (!$licenseRequest) {
            return back()->withErrors('No pending license request');
        }

        $tenant->update(['status' => 'approved']);

        // Approve license request
        $licenseRequest->update(['status' => 'approved']);

        // Allocate license to tenant
        TenantLicenseAllocation::create([
            'tenant_id' => $tenant->id,
            'license_id' => $licenseRequest->license_id,
            'allocated_seats' => License::find($licenseRequest->license_id)->user_limit,
        ]);

        return back()->with('success', 'Tenant approved and license assigned.');
    }


}
