<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(LicenseSeeder::class);
        $this->call(RolePermissionSeeder::class);
        $this->call(TenantSeeder::class);
        $this->call(ServiceSeeder::class);
        $this->call(PromotionSeeder::class);
        $this->call(GlobalPaymentMethodSeeder::class);
    }
}
