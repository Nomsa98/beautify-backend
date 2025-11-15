<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class RolePermissionSeeder extends Seeder
{
    /**
     * @return void
     */
    public function run(): void
    {
        $permissions = [
            // Dashboard
            'view dashboard',
            
            // Client Management
            'view clients',
            'create clients',
            'edit clients',
            'delete clients',
            'export clients',
            'view limited client info',
            
            // Appointment Management
            'view appointments',
            'view own appointments',
            'view own schedule',
            'create appointments',
            'edit appointments',
            'delete appointments',
            'manage bookings',
            'assign appointments',
            'mark services complete',
            'update availability',
            'cancel appointments',
            'reschedule appointments',
            
            // Service Management
            'view services',
            'manage services',
            'create services',
            'edit services',
            'delete services',
            'manage pricing',
            'configure service offerings',
            'book services',
            'rate services',
            'review services',
            
            // Staff Management
            'view staff',
            'create staff',
            'edit staff',
            'delete staff',
            'manage schedules',
            'view performance',
            'create users in salon',
            'edit users in salon',
            'delete users in salon',
            
            // Financial Management
            'view payments',
            'process payments',
            'take payments',
            'view reports',
            'view full reports',
            'view analytics',
            'manage discounts',
            'manage subscriptions',
            'manage billing',
            'view own payment history',
            
            // Inventory Management
            'view inventory',
            'manage inventory',
            'track products',
            'manage suppliers',
            
            // System Administration
            'manage users',
            'manage roles',
            'view audit logs',
            'manage settings',
            'manage tenant',
            'manage salon profile',
            
            // Communication
            'send notifications',
            'manage promotions',
            'view feedback',
            'receive reminders',
            
            // Customer Operations
            'manage customer checkins',
            'view appointment calendar',
            'view own bookings',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // 1. Owner Role (Service Provider) - Full business control for their tenant
        $owner = Role::firstOrCreate(['name' => 'Owner', 'guard_name' => 'web']);
        $owner->syncPermissions([
            'view dashboard',
            // User Management within salon
            'create users in salon', 'edit users in salon', 'delete users in salon',
            // Salon Management
            'manage salon profile', 'manage settings', 'manage subscriptions', 'manage billing',
            // Full Reports & Analytics
            'view full reports', 'view analytics',
            // All Appointments & Services
            'view appointments', 'create appointments', 'edit appointments', 'delete appointments', 'manage bookings',
            'configure service offerings', 'view services', 'manage services', 'create services', 'edit services', 'delete services', 'manage pricing',
            // Client Management
            'view clients', 'create clients', 'edit clients', 'delete clients', 'export clients',
            // Staff Management
            'view staff', 'create staff', 'edit staff', 'delete staff', 'manage schedules', 'view performance',
            // Financial Management
            'view payments', 'process payments', 'view reports', 'manage discounts',
            // Inventory & Communication
            'view inventory', 'manage inventory', 'track products', 'manage suppliers',
            'send notifications', 'manage promotions', 'view feedback',
        ]);

        // 2. Manager Role - Day-to-day operations management
        $manager = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $manager->syncPermissions([
            'view dashboard',
            // Staff Management
            'manage schedules', 'assign appointments', 'view staff', 'view performance',
            // Reports & Analytics
            'view reports', 'view analytics',
            // Service & Inventory Management
            'manage services', 'view services', 'create services', 'edit services',
            'view inventory', 'manage inventory', 'track products',
            // Client & Appointment Management
            'view clients', 'create clients', 'edit clients',
            'view appointments', 'create appointments', 'edit appointments', 'manage bookings',
            // Communication
            'send notifications', 'view feedback',
        ]);

        // 3. Staff Role (Stylist, Beautician, Therapist, etc.) - Service providers
        $staff = Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        $staff->syncPermissions([
            'view dashboard',
            // Own Schedule Management
            'view own schedule', 'mark services complete', 'update availability',
            // Limited Client Info
            'view limited client info',
            // Own Appointments
            'view own appointments',
            // Basic Service Viewing
            'view services',
        ]);

        // 4. Receptionist Role - Front desk operations
        $receptionist = Role::firstOrCreate(['name' => 'Receptionist', 'guard_name' => 'web']);
        $receptionist->syncPermissions([
            'view dashboard',
            // Booking Management
            'create appointments', 'reschedule appointments', 'cancel appointments', 'manage bookings',
            // Customer Management
            'manage customer checkins', 'view clients', 'create clients', 'edit clients',
            // Payment Processing
            'take payments', 'process payments', 'view payments',
            // Calendar & Services
            'view appointment calendar', 'view services', 'view staff',
        ]);

        // 5. Customer Role - End-user booking services
        $customer = Role::firstOrCreate(['name' => 'Customer', 'guard_name' => 'web']);
        $customer->syncPermissions([
            'view dashboard',
            // Service Booking
            'book services', 'view services', 'view staff',
            // Own Bookings Management
            'view own bookings', 'view own appointments', 'cancel appointments', 'reschedule appointments',
            // Service Interaction
            'rate services', 'review services',
            // Payment & Communication
            'view own payment history', 'receive reminders',
        ]);

        // 6. Guest Role - Limited view access (no login required)
        $guest = Role::firstOrCreate(['name' => 'Guest', 'guard_name' => 'web']);
        $guest->syncPermissions([
            'view services',
            'view staff',
        ]);

        // 7. Super Admin Role - Platform administrator with full system access
        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superAdmin->syncPermissions(Permission::all());
    }
}
