<?php

namespace Database\Seeders;

use App\Models\License;
use Illuminate\Database\Seeder;

class LicenseSeeder extends Seeder
{
    /**
     * @return void
     */
    public function run(): void
    {
        $licenses = [
            [
                'name' => 'Free',
                'user_limit' => 1,
                'price' => 0.00,
                'features' => ['basic_dashboard'],
                'is_active' => true,
            ],
            [
                'name' => 'Starter',
                'user_limit' => 10,
                'price' => 199.00,
                'features' => ['basic_dashboard', 'booking'],
                'is_active' => true,
            ],
            [
                'name' => 'Pro',
                'user_limit' => 20,
                'price' => 399.00,
                'features' => ['basic_dashboard', 'booking', 'advanced_reports'],
                'is_active' => true,
            ],
            [
                'name' => 'Enterprise',
                'user_limit' => 50,
                'price' => 799.00,
                'features' => ['everything'],
                'is_active' => true,
            ],
        ];

        foreach ($licenses as $license) {
            License::create([
                'name' => $license['name'],
                'user_limit' => $license['user_limit'],
                'price' => $license['price'],
                'features' => json_encode($license['features']),
                'is_active' => $license['is_active'],
            ]);
        }
    }
}
