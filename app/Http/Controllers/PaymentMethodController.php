<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class PaymentMethodController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        // Return global payment methods (tenant_id is null)
        $paymentMethods = PaymentMethod::whereNull('tenant_id')
            ->when($request->has('active_only'), function ($query) {
                return $query->active();
            })
            ->ordered()
            ->get();

        return response()->json([
            'payment_methods' => $paymentMethods,
            'total' => $paymentMethods->count()
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:cash,card,bank_transfer,mobile,crypto,other',
            'description' => 'nullable|string',
            'config' => 'nullable|array',
            'is_active' => 'boolean',
            'requires_reference' => 'boolean',
            'processing_fee_percentage' => 'numeric|min:0|max:100',
            'processing_fee_fixed' => 'numeric|min:0',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'sort_order' => 'integer|min:0',
        ]);

        $validated['tenant_id'] = $request->user()->tenant_id;

        $paymentMethod = PaymentMethod::create($validated);

        return response()->json([
            'message' => 'Payment method created successfully',
            'payment_method' => $paymentMethod
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        // Ensure the payment method belongs to the user's tenant
        if ($paymentMethod->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Payment method not found'], 404);
        }

        return response()->json(['payment_method' => $paymentMethod]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        // Ensure the payment method belongs to the user's tenant
        if ($paymentMethod->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Payment method not found'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:cash,card,bank_transfer,mobile,crypto,other',
            'description' => 'nullable|string',
            'config' => 'nullable|array',
            'is_active' => 'boolean',
            'requires_reference' => 'boolean',
            'processing_fee_percentage' => 'numeric|min:0|max:100',
            'processing_fee_fixed' => 'numeric|min:0',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'sort_order' => 'integer|min:0',
        ]);

        $paymentMethod->update($validated);

        return response()->json([
            'message' => 'Payment method updated successfully',
            'payment_method' => $paymentMethod
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        // Ensure the payment method belongs to the user's tenant
        if ($paymentMethod->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Payment method not found'], 404);
        }

        // Soft delete by setting is_active to false instead of hard delete
        // to maintain referential integrity with existing transactions
        $paymentMethod->update(['is_active' => false]);

        return response()->json([
            'message' => 'Payment method deactivated successfully'
        ]);
    }

    /**
     * Reactivate a deactivated payment method.
     */
    public function reactivate(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        // Ensure the payment method belongs to the user's tenant
        if ($paymentMethod->tenant_id !== $request->user()->tenant_id) {
            return response()->json(['message' => 'Payment method not found'], 404);
        }

        $paymentMethod->update(['is_active' => true]);

        return response()->json([
            'message' => 'Payment method reactivated successfully',
            'payment_method' => $paymentMethod
        ]);
    }

    /**
     * Get payment method types with their configurations.
     */
    public function types(): JsonResponse
    {
        $types = [
            'cash' => [
                'name' => 'Cash',
                'icon' => 'banknote',
                'color' => '#10b981',
                'requires_reference' => false,
                'config_fields' => []
            ],
            'card' => [
                'name' => 'Card Payment',
                'icon' => 'credit-card',
                'color' => '#3b82f6',
                'requires_reference' => true,
                'config_fields' => [
                    'merchant_id' => 'Merchant ID',
                    'terminal_id' => 'Terminal ID'
                ]
            ],
            'bank_transfer' => [
                'name' => 'Bank Transfer',
                'icon' => 'building-2',
                'color' => '#8b5cf6',
                'requires_reference' => true,
                'config_fields' => [
                    'account_number' => 'Account Number',
                    'bank_name' => 'Bank Name'
                ]
            ],
            'mobile' => [
                'name' => 'Mobile Payment',
                'icon' => 'smartphone',
                'color' => '#f59e0b',
                'requires_reference' => true,
                'config_fields' => [
                    'provider' => 'Provider (e.g., PayPal, Apple Pay)',
                    'merchant_id' => 'Merchant ID'
                ]
            ],
            'crypto' => [
                'name' => 'Cryptocurrency',
                'icon' => 'coins',
                'color' => '#ef4444',
                'requires_reference' => true,
                'config_fields' => [
                    'wallet_address' => 'Wallet Address',
                    'currency' => 'Currency (e.g., BTC, ETH)'
                ]
            ],
            'other' => [
                'name' => 'Other',
                'icon' => 'more-horizontal',
                'color' => '#6b7280',
                'requires_reference' => false,
                'config_fields' => []
            ]
        ];

        return response()->json(['types' => $types]);
    }

    /**
     * Get active payment methods for public/guest access
     */
    public function publicIndex(Request $request): JsonResponse
    {
        // Return global payment methods (same as authenticated)
        $paymentMethods = PaymentMethod::whereNull('tenant_id')
            ->active()
            ->ordered()
            ->get();

        return response()->json([
            'payment_methods' => $paymentMethods,
            'total' => $paymentMethods->count()
        ]);
    }
}
