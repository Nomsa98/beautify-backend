<?php

namespace App\Http\Controllers;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CustomerWalletController extends Controller
{
    /**
     * Get customer wallet data
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Get or create wallet
            $wallet = Wallet::firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'currency' => 'ZAR', 'is_active' => true]
            );

            // Get transactions
            $transactions = WalletTransaction::where('wallet_id', $wallet->id)
                ->with('paymentMethod')
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();

            // Calculate totals
            $totalSpent = WalletTransaction::where('wallet_id', $wallet->id)
                ->where('type', 'debit')
                ->where('status', 'completed')
                ->sum('amount');

            $totalCredited = WalletTransaction::where('wallet_id', $wallet->id)
                ->where('type', 'credit')
                ->where('status', 'completed')
                ->sum('amount');

            return response()->json([
                'success' => true,
                'data' => [
                    'balance' => (float) $wallet->balance,
                    'currency' => $wallet->currency,
                    'total_spent' => (float) $totalSpent,
                    'total_credited' => (float) $totalCredited,
                    'transactions' => $transactions
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch wallet data',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Add funds to wallet
     */
    public function addFunds(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'amount' => 'required|numeric|min:1',
                'payment_method_id' => 'required|exists:payment_methods,id'
            ]);

            $user = $request->user();
            
            // Get or create wallet
            $wallet = Wallet::firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'currency' => 'ZAR', 'is_active' => true]
            );

            // Add funds
            $transaction = $wallet->credit(
                $validated['amount'],
                'Wallet top-up',
                null,
                $validated['payment_method_id']
            );

            return response()->json([
                'success' => true,
                'message' => 'Funds added successfully',
                'data' => [
                    'transaction' => $transaction,
                    'new_balance' => (float) $wallet->fresh()->balance
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add funds',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get transaction history
     */
    public function transactions(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $wallet = Wallet::where('user_id', $user->id)->first();

            if (!$wallet) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }

            $transactions = WalletTransaction::where('wallet_id', $wallet->id)
                ->with(['paymentMethod', 'appointment'])
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $transactions
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch transactions',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }
}
