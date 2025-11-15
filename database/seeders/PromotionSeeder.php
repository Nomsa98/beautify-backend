<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;
use Carbon\Carbon;

class PromotionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get some services to add promotions to
        $services = Service::all();
        
        if ($services->count() > 0) {
            // Add promotions to selected services
            $promotionalServices = [
                [
                    'service_name' => 'Classic Manicure',
                    'promotion_title' => 'New Year Special',
                    'promotion_description' => 'Start the year with beautiful nails!',
                    'promotion_discount_percentage' => 25,
                    'promotion_start_date' => Carbon::now()->subDays(5),
                    'promotion_end_date' => Carbon::now()->addDays(30),
                ],
                [
                    'service_name' => 'Deep Tissue Massage',
                    'promotion_title' => 'Stress Relief Package',
                    'promotion_description' => 'Relax and unwind with our therapeutic massage',
                    'promotion_discount_percentage' => 20,
                    'promotion_start_date' => Carbon::now()->subDays(3),
                    'promotion_end_date' => Carbon::now()->addDays(14),
                ],
                [
                    'service_name' => 'Women\'s Haircut & Style',
                    'promotion_title' => 'Fresh Look Friday',
                    'promotion_description' => 'Transform your style with our expert stylists',
                    'promotion_discount_percentage' => 15,
                    'promotion_start_date' => Carbon::now()->subDays(1),
                    'promotion_end_date' => Carbon::now()->addDays(21),
                ],
                [
                    'service_name' => 'Facial Treatment',
                    'promotion_title' => 'Glow Up Special',
                    'promotion_description' => 'Achieve radiant skin with our signature facial',
                    'promotion_discount_percentage' => 30,
                    'promotion_start_date' => Carbon::now(),
                    'promotion_end_date' => Carbon::now()->addDays(10),
                ],
                [
                    'service_name' => 'Hair Color (Full)',
                    'promotion_title' => 'Color Transformation',
                    'promotion_description' => 'Bold new you with professional hair coloring',
                    'promotion_discount_percentage' => 18,
                    'promotion_start_date' => Carbon::now()->addDays(2),
                    'promotion_end_date' => Carbon::now()->addDays(25),
                ],
            ];

            foreach ($promotionalServices as $promoData) {
                $service = $services->where('name', $promoData['service_name'])->first();
                
                if ($service) {
                    $originalPrice = $service->price;
                    $discountPercentage = $promoData['promotion_discount_percentage'];
                    $promotionPrice = $originalPrice * (1 - $discountPercentage / 100);
                    
                    $service->update([
                        'is_on_promotion' => true,
                        'promotion_price' => $promotionPrice,
                        'promotion_discount_percentage' => $discountPercentage,
                        'promotion_title' => $promoData['promotion_title'],
                        'promotion_description' => $promoData['promotion_description'],
                        'promotion_start_date' => $promoData['promotion_start_date'],
                        'promotion_end_date' => $promoData['promotion_end_date'],
                    ]);
                }
            }
        }
    }
}
