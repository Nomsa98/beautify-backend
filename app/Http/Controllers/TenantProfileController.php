<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class TenantProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenant = Tenant::find($user->tenant_id);

        if (!$tenant) {
            return response()->json(['message' => 'Tenant not found'], 404);
        }

        return response()->json(['tenant' => $tenant]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenant = Tenant::find($user->tenant_id);

        if (!$tenant) {
            return response()->json(['message' => 'Tenant not found'], 404);
        }

        if (!$user->hasAnyRole(['Owner', 'Admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255'],
            'address' => ['sometimes', 'string', 'max:500'],
            'phone' => ['sometimes', 'string', 'max:20'],
            'description' => ['nullable', 'string'],
            'business_description' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'business_license' => ['nullable', 'string', 'max:255'],
            'operating_hours' => ['nullable', 'array'],
            'operating_hours.*.day' => ['required_with:operating_hours', 'string'],
            'operating_hours.*.open' => ['nullable', 'string'],
            'operating_hours.*.close' => ['nullable', 'string'],
            'operating_hours.*.closed' => ['required_with:operating_hours', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $tenant->update($validator->validated());

        return response()->json([
            'message' => 'Tenant profile updated successfully',
            'tenant' => $tenant->fresh()
        ]);
    }
}
