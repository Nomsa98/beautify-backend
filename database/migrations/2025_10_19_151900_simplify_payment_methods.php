<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\PaymentMethod;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Disable foreign key checks temporarily
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        
        // Delete all existing payment methods
        PaymentMethod::truncate();
        
        // Re-enable foreign key checks
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        
        // Create simplified global payment methods
        $paymentMethods = [
            [
                'tenant_id' => null, // Global
                'name' => 'Online Payment',
                'type' => 'card', // Use 'card' type for Paystack
                'description' => 'Pay securely online via Paystack (Card, EFT, Mobile Money, etc.)',
                'is_active' => true,
                'requires_reference' => true,
                'processing_fee_percentage' => 2.5,
                'processing_fee_fixed' => 0,
                'icon' => 'credit-card',
                'color' => '#3b82f6',
                'sort_order' => 1,
                'config' => json_encode([
                    'gateway' => 'paystack',
                    'supports' => ['card', 'bank_transfer', 'mobile_money', 'ussd', 'qr']
                ])
            ],
            [
                'tenant_id' => null, // Global
                'name' => 'Cash',
                'type' => 'cash',
                'description' => 'Pay with cash at the salon (staff will confirm payment)',
                'is_active' => true,
                'requires_reference' => false,
                'processing_fee_percentage' => 0,
                'processing_fee_fixed' => 0,
                'icon' => 'banknote',
                'color' => '#10b981',
                'sort_order' => 2,
                'config' => json_encode([
                    'requires_staff_confirmation' => true
                ])
            ],
            [
                'tenant_id' => null, // Global
                'name' => 'Wallet',
                'type' => 'wallet',
                'description' => 'Pay using your wallet balance',
                'is_active' => true,
                'requires_reference' => false,
                'processing_fee_percentage' => 0,
                'processing_fee_fixed' => 0,
                'icon' => 'wallet',
                'color' => '#8b5cf6',
                'sort_order' => 3,
                'config' => json_encode([
                    'instant_payment' => true
                ])
            ],
        ];
        
        foreach ($paymentMethods as $method) {
            DB::table('payment_methods')->insert(array_merge($method, [
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore old payment methods if needed
        PaymentMethod::truncate();
    }
};
