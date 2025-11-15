<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\License;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $freeLicense = License::where('name', 'Free')->first();
        
        // Create approved tenants (existing salons)
        $tenants = [
            [
                'name' => 'Glamour Beauty Salon',
                'license_id' => $freeLicense->id,
                'license_status' => 'approved',
                'approval_status' => 'approved',
                'is_active' => true,
                'business_description' => 'Premium beauty salon offering hair, nails, and makeup services.',
                'business_license' => 'BL-2024-001',
                'tax_id' => 'TAX-001',
            ],
            [
                'name' => 'Elite Spa & Wellness',
                'license_id' => $freeLicense->id,
                'license_status' => 'approved',
                'approval_status' => 'approved',
                'is_active' => true,
                'business_description' => 'Luxury spa and wellness center with holistic treatments.',
                'business_license' => 'BL-2024-002',
                'tax_id' => 'TAX-002',
            ],
            [
                'name' => 'Modern Hair Studio',
                'license_id' => $freeLicense->id,
                'license_status' => 'approved',
                'approval_status' => 'approved',
                'is_active' => true,
                'business_description' => 'Contemporary hair salon specializing in modern cuts and coloring.',
                'business_license' => 'BL-2024-003',
                'tax_id' => 'TAX-003',
            ],
        ];

        // Create pending tenants (for testing approval flow)
        $pendingTenants = [
            [
                'name' => 'Beauty Bliss Salon',
                'license_id' => $freeLicense->id,
                'license_status' => 'pending',
                'approval_status' => 'pending',
                'is_active' => false,
                'business_description' => 'New beauty salon offering comprehensive beauty services.',
                'business_license' => 'BL-2024-004',
                'tax_id' => 'TAX-004',
            ],
            [
                'name' => 'Radiant Skin Spa',
                'license_id' => $freeLicense->id,
                'license_status' => 'pending',
                'approval_status' => 'pending',
                'is_active' => false,
                'business_description' => 'Specialized skincare and facial treatment center.',
                'business_license' => 'BL-2024-005',
                'tax_id' => 'TAX-005',
            ],
        ];

        // Create approved tenants with owner users
        foreach ($tenants as $tenantData) {
            $tenant = Tenant::create($tenantData);
            
            // Create an owner user for each tenant
            $user = User::create([
                'name' => 'Owner User',
                'email' => 'owner@' . strtolower(str_replace(' ', '', $tenant->name)) . '.com',
                'password' => Hash::make('password123'),
                'tenant_id' => $tenant->id,
            ]);
            
            $user->assignRole('Owner');
        }

        // Create pending tenants with owner users (awaiting approval)
        foreach ($pendingTenants as $tenantData) {
            $tenant = Tenant::create($tenantData);
            
            // Create an owner user for pending tenant
            $user = User::create([
                'name' => 'Pending Owner',
                'email' => 'owner@' . strtolower(str_replace(' ', '', $tenant->name)) . '.com',
                'password' => Hash::make('password123'),
                'tenant_id' => $tenant->id,
            ]);
            
            $user->assignRole('Owner');
        }

        // Create Super Admin user (platform administrator)
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@platform.com',
            'password' => Hash::make('password123'),
            'tenant_id' => null, // Super Admin is not tied to any tenant
        ]);
        
        $superAdmin->assignRole('Super Admin');
    }
}
