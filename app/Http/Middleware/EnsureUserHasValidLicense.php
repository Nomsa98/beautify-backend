<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureUserHasValidLicense
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return RedirectResponse|JsonResponse|mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = auth()->user();

        if (!$user) {
            return $this->respondWithError($request, 'User not authenticated.');
        }

        // Skip license validation for Super Admin, Customer, and Guest roles
        if ($user->hasRole(['Super Admin', 'Customer', 'Guest'])) {
            return $next($request);
        }

        if (!$user->tenant) {
            return $this->respondWithError($request, 'Service provider account requires tenant association. Please contact support.');
        }

        // License validation for service providers (users with tenants)
        if ($user->tenant->license_status !== 'approved') {
            return $this->respondWithError($request, 'Your tenant application is still pending approval. Please contact support.');
        }

        if (!$user->license) {
            return $this->respondWithError($request, 'You do not have a valid license assigned. Contact your administrator.');
        }

        return $next($request);
    }

    /**
     * @param Request $request
     * @param string $message
     * @return JsonResponse|RedirectResponse
     */
    private function respondWithError(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $message,
                'error' => 'license_validation_failed'
            ], 403);
        }

        // For web routes, logout and redirect
        if (Auth::check()) {
            Auth::guard('web')->logout();
        }

        return redirect()->route('login')->withErrors([
            'email' => $message
        ]);
    }
}
