<?php

namespace App\Http\Controllers\Auth;
use App\Roles;
use App\Models\Role;
use App\Models\User;
use App\Models\Tenant;
use App\Models\License;
use App\Services\RewardsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Auth\Events\Registered;

class RegisteredUserController extends Controller
{
    /**
     * @param Request $request
     * @return Response|JsonResponse
     */
    public function store(Request $request): Response|JsonResponse
    {
        $userType = $request->input('user_type', 'customer');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'phone' => ['required', 'string', 'max:20'],
            'user_type' => ['required', 'in:customer,service_provider'],
            'referral_code' => ['nullable', 'string', 'exists:users,referral_code'],
        ];

        if ($userType === 'service_provider') {
            $rules['business_name'] = ['required', 'string', 'max:255'];
            $rules['business_address'] = ['required', 'string', 'max:500'];
            $rules['business_phone'] = ['required', 'string', 'max:20'];
            $rules['business_description'] = ['nullable', 'string', 'max:1000'];
            $rules['business_license'] = ['nullable', 'string', 'max:255'];
            $rules['tax_id'] = ['nullable', 'string', 'max:255'];
        }

        $request->validate($rules);

        $tenant = null;

        // Create tenant only for service providers
        if ($userType === 'service_provider') {
            $license = License::where('name', 'Free')->first();

            $tenant = Tenant::create([
                'name' => $request->business_name,
                'email' => $request->email,
                'address' => $request->business_address,
                'phone' => $request->business_phone,
                'description' => $request->business_description,
                'business_description' => $request->business_description,
                'business_license' => $request->business_license,
                'tax_id' => $request->tax_id,
                'license_id' => $license->id,
                'license_status' => 'pending',
                'approval_status' => 'pending',
                'is_active' => false,
            ]);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->string('password')),
            'tenant_id' => $tenant ? $tenant->id : null,
        ]);

        $roleName = $userType === 'customer' ? Roles::CUSTOMER : 'Owner';
        $role = Role::where('name', $roleName)->first();

        if ($role) {
            $user->assignRole($role);
        } else {
            // Fallback to Customer role if role not found
            $fallbackRole = Role::where('name', 'Customer')->first();
            if ($fallbackRole) {
                $user->assignRole($fallbackRole);
            }
        }

        event(new Registered($user));

        // Track referral if code was provided (only for customers)
        if ($userType === 'customer' && $request->filled('referral_code')) {
            $rewardsService = app(RewardsService::class);
            $rewardsService->trackReferral($user, $request->referral_code);
        }

        // Don't auto-login service providers with pending approval
        if ($userType === 'customer') {
            Auth::login($user);
            return response()->noContent();
        }

        // For service providers, return success message without login
        return response()->json([
            'message' => 'Registration successful! Your application is pending approval.',
            'status' => 'pending_approval',
            'user_type' => 'service_provider'
        ], 201);
    }
}
