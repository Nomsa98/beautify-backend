<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenants = Tenant::all();
        
        // Default placeholder images by category
        $defaultImages = [
            'Nails' => 'https://images.unsplash.com/photo-1604654894610-df63bc536371?w=400&h=300&fit=crop&crop=center',
            'Beauty' => 'https://images.unsplash.com/photo-1560472354-b33ff0c44a43?w=400&h=300&fit=crop&crop=center',
            'Skincare' => 'https://images.unsplash.com/photo-1570172619644-dfd03ed5d881?w=400&h=300&fit=crop&crop=center',
            'Massage' => 'https://images.unsplash.com/photo-1544161515-4ab6ce6db874?w=400&h=300&fit=crop&crop=center',
            'Body Treatment' => 'https://images.unsplash.com/photo-1571019613454-1cb2f99b2d8b?w=400&h=300&fit=crop&crop=center',
            'Hair' => 'https://images.unsplash.com/photo-1562322140-8baeececf3df?w=400&h=300&fit=crop&crop=center',
            'Hair Color' => 'https://images.unsplash.com/photo-1522337360788-8b13dee7a37e?w=400&h=300&fit=crop&crop=center',
            'Hair Treatment' => 'https://images.unsplash.com/photo-1521590832167-7bcbfaa6381f?w=400&h=300&fit=crop&crop=center',
        ];

        $servicesByTenant = [
            'Glamour Beauty Salon' => [
                // Nails
                ['name' => 'Classic Manicure', 'description' => 'Professional nail care with polish application', 'price' => 35.00, 'duration_minutes' => 45, 'category' => 'Nails', 'image_url' => $defaultImages['Nails']],
                ['name' => 'Deluxe Pedicure', 'description' => 'Relaxing foot treatment with exfoliation and massage', 'price' => 55.00, 'duration_minutes' => 60, 'category' => 'Nails', 'image_url' => $defaultImages['Nails']],
                ['name' => 'Gel Manicure', 'description' => 'Long-lasting gel polish manicure', 'price' => 45.00, 'duration_minutes' => 60, 'category' => 'Nails', 'image_url' => $defaultImages['Nails']],
                ['name' => 'French Manicure', 'description' => 'Classic French tip nail design', 'price' => 40.00, 'duration_minutes' => 50, 'category' => 'Nails', 'image_url' => $defaultImages['Nails']],
                ['name' => 'Nail Art Design', 'description' => 'Custom nail art and decorative designs', 'price' => 60.00, 'duration_minutes' => 75, 'category' => 'Nails', 'image_url' => $defaultImages['Nails']],
                
                // Beauty & Skincare
                ['name' => 'Eyebrow Threading', 'description' => 'Precise eyebrow shaping using threading technique', 'price' => 25.00, 'duration_minutes' => 30, 'category' => 'Beauty', 'image_url' => $defaultImages['Beauty']],
                ['name' => 'Facial Treatment', 'description' => 'Deep cleansing facial with moisturizing treatment', 'price' => 75.00, 'duration_minutes' => 75, 'category' => 'Skincare', 'image_url' => $defaultImages['Skincare']],
                ['name' => 'Makeup Application', 'description' => 'Professional makeup for special occasions', 'price' => 65.00, 'duration_minutes' => 60, 'category' => 'Beauty', 'image_url' => $defaultImages['Beauty']],
                ['name' => 'Eyebrow Tinting', 'description' => 'Semi-permanent eyebrow color enhancement', 'price' => 30.00, 'duration_minutes' => 45, 'category' => 'Beauty', 'image_url' => $defaultImages['Beauty']],
                ['name' => 'Eyelash Extensions', 'description' => 'Individual lash extensions for fuller look', 'price' => 120.00, 'duration_minutes' => 120, 'category' => 'Beauty', 'image_url' => $defaultImages['Beauty']],
                ['name' => 'Microdermabrasion', 'description' => 'Exfoliating treatment for smoother skin', 'price' => 85.00, 'duration_minutes' => 60, 'category' => 'Skincare', 'image_url' => $defaultImages['Skincare']],
                ['name' => 'Chemical Peel', 'description' => 'Professional skin resurfacing treatment', 'price' => 95.00, 'duration_minutes' => 45, 'category' => 'Skincare', 'image_url' => $defaultImages['Skincare']],
            ],
            'Elite Spa & Wellness' => [
                // Massage
                ['name' => 'Deep Tissue Massage', 'description' => 'Therapeutic massage targeting muscle tension', 'price' => 120.00, 'duration_minutes' => 90, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Hot Stone Therapy', 'description' => 'Relaxing massage with heated stones', 'price' => 140.00, 'duration_minutes' => 90, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Couples Massage', 'description' => 'Relaxing massage experience for two', 'price' => 220.00, 'duration_minutes' => 90, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Swedish Massage', 'description' => 'Classic relaxation massage with gentle strokes', 'price' => 100.00, 'duration_minutes' => 60, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Prenatal Massage', 'description' => 'Specialized massage for expecting mothers', 'price' => 110.00, 'duration_minutes' => 60, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Sports Massage', 'description' => 'Targeted massage for athletic recovery', 'price' => 130.00, 'duration_minutes' => 75, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                
                // Skincare & Body Treatments
                ['name' => 'Aromatherapy Facial', 'description' => 'Rejuvenating facial with essential oils', 'price' => 95.00, 'duration_minutes' => 75, 'category' => 'Skincare', 'image_url' => $defaultImages['Skincare']],
                ['name' => 'Body Wrap Treatment', 'description' => 'Detoxifying body treatment with natural ingredients', 'price' => 110.00, 'duration_minutes' => 90, 'category' => 'Body Treatment', 'image_url' => $defaultImages['Body Treatment']],
                ['name' => 'Salt Scrub Exfoliation', 'description' => 'Full body exfoliation with mineral salts', 'price' => 85.00, 'duration_minutes' => 60, 'category' => 'Body Treatment', 'image_url' => $defaultImages['Body Treatment']],
                ['name' => 'Mud Wrap Therapy', 'description' => 'Purifying mud treatment for skin detox', 'price' => 125.00, 'duration_minutes' => 75, 'category' => 'Body Treatment', 'image_url' => $defaultImages['Body Treatment']],
                ['name' => 'Reflexology Session', 'description' => 'Therapeutic foot massage targeting pressure points', 'price' => 80.00, 'duration_minutes' => 45, 'category' => 'Massage', 'image_url' => $defaultImages['Massage']],
                ['name' => 'Oxygen Facial', 'description' => 'Revitalizing facial with oxygen infusion', 'price' => 115.00, 'duration_minutes' => 60, 'category' => 'Skincare', 'image_url' => $defaultImages['Skincare']],
            ],
            'Modern Hair Studio' => [
                // Hair Cuts & Styling
                ['name' => 'Women\'s Haircut & Style', 'description' => 'Professional cut and styling for women', 'price' => 65.00, 'duration_minutes' => 60, 'category' => 'Hair', 'image_url' => $defaultImages['Hair']],
                ['name' => 'Men\'s Haircut', 'description' => 'Classic or modern men\'s haircut', 'price' => 35.00, 'duration_minutes' => 30, 'category' => 'Hair', 'image_url' => $defaultImages['Hair']],
                ['name' => 'Blowout Styling', 'description' => 'Professional blow dry and styling', 'price' => 45.00, 'duration_minutes' => 45, 'category' => 'Hair', 'image_url' => $defaultImages['Hair']],
                ['name' => 'Updo Styling', 'description' => 'Elegant updo for special occasions', 'price' => 75.00, 'duration_minutes' => 60, 'category' => 'Hair', 'image_url' => $defaultImages['Hair']],
                ['name' => 'Beard Trim & Style', 'description' => 'Professional beard grooming and styling', 'price' => 25.00, 'duration_minutes' => 30, 'category' => 'Hair', 'image_url' => $defaultImages['Hair']],
                
                // Hair Color
                ['name' => 'Hair Color (Full)', 'description' => 'Complete hair coloring service', 'price' => 125.00, 'duration_minutes' => 180, 'category' => 'Hair Color', 'image_url' => $defaultImages['Hair Color']],
                ['name' => 'Highlights', 'description' => 'Partial hair highlighting', 'price' => 95.00, 'duration_minutes' => 120, 'category' => 'Hair Color', 'image_url' => $defaultImages['Hair Color']],
                ['name' => 'Balayage', 'description' => 'Hand-painted highlighting technique', 'price' => 150.00, 'duration_minutes' => 180, 'category' => 'Hair Color', 'image_url' => $defaultImages['Hair Color']],
                ['name' => 'Root Touch-up', 'description' => 'Color refresh for grown-out roots', 'price' => 65.00, 'duration_minutes' => 90, 'category' => 'Hair Color', 'image_url' => $defaultImages['Hair Color']],
                ['name' => 'Color Correction', 'description' => 'Professional color fixing and adjustment', 'price' => 200.00, 'duration_minutes' => 240, 'category' => 'Hair Color', 'image_url' => $defaultImages['Hair Color']],
                
                // Hair Treatments
                ['name' => 'Keratin Treatment', 'description' => 'Hair smoothing and strengthening treatment', 'price' => 200.00, 'duration_minutes' => 180, 'category' => 'Hair Treatment', 'image_url' => $defaultImages['Hair Treatment']],
                ['name' => 'Deep Conditioning', 'description' => 'Intensive moisture treatment for damaged hair', 'price' => 55.00, 'duration_minutes' => 45, 'category' => 'Hair Treatment', 'image_url' => $defaultImages['Hair Treatment']],
                ['name' => 'Scalp Treatment', 'description' => 'Therapeutic scalp massage and treatment', 'price' => 40.00, 'duration_minutes' => 30, 'category' => 'Hair Treatment', 'image_url' => $defaultImages['Hair Treatment']],
                ['name' => 'Hair Extensions', 'description' => 'Professional hair extension application', 'price' => 300.00, 'duration_minutes' => 180, 'category' => 'Hair Treatment', 'image_url' => $defaultImages['Hair Treatment']],
            ],
        ];

        foreach ($tenants as $tenant) {
            if (isset($servicesByTenant[$tenant->name])) {
                foreach ($servicesByTenant[$tenant->name] as $serviceData) {
                    Service::create([
                        'tenant_id' => $tenant->id,
                        'name' => $serviceData['name'],
                        'description' => $serviceData['description'],
                        'price' => $serviceData['price'],
                        'duration_minutes' => $serviceData['duration_minutes'],
                        'category' => $serviceData['category'],
                        'image_url' => $serviceData['image_url'],
                        'is_active' => true,
                    ]);
                }
            }
        }
    }
}
