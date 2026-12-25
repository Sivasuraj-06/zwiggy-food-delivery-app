<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data ported from the original static order.php menu (prices converted to paise).
 * Every demo account uses the password "password": never seed this into production.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Refusing to seed demo accounts in production.');

            return;
        }

        // Seeding is trusted code, so mass-assignment guards (role, is_active, user_id...) are lifted here only.
        Model::unguarded(fn () => $this->seed());
    }

    private function seed(): void
    {
        $hash = Hash::make('password');
        $make = fn (string $name, string $email, string $role) => User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => $hash, 'phone' => '9876543210', 'role' => $role, 'email_verified_at' => now(), 'is_active' => true],
        );

        $admin = $make('Zwiggy Admin', 'admin@zwiggy.test', 'admin');
        $owner = $make('Restaurant Owner', 'owner@zwiggy.test', 'owner');
        $customer = $make('Demo Customer', 'customer@zwiggy.test', 'customer');
        $make('Demo Courier', 'delivery@zwiggy.test', 'delivery');

        Address::updateOrCreate(['user_id' => $customer->id, 'label' => 'Home'], [
            'line1' => '12 Gandhi Road', 'city' => 'Vellore', 'pincode' => '632004',
            'phone' => '9876543210', 'latitude' => 12.9300, 'longitude' => 79.1500, 'is_default' => true,
        ]);

        $catalog = [
            ['Italian Den', 'italian-den', 'Italian', 'images/restaurant-1.jpg', 12.9165, 79.1325,
                'Delicious Italian cuisine with a variety of pasta and pizza options.', [
                    ['Spaghetti & Meatball', 359, 'images/sm.jpg', 'Main'],
                    ['Margherita Pizza', 299, 'images/istockphoto-1280329631-612x612.jpg', 'Main'],
                    ['Cheesy Pasta', 199, 'images/pasta.jpg', 'Main'],
                    ['Tiramisu', 519, 'images/Tiramisu.jpg', 'Dessert'],
                ]],
            ['Mexicano', 'mexicano', 'Mexican', 'images/restaurant-2.jpg', 12.9201, 79.1290,
                'Authentic Mexican dishes that bring the flavors of Mexico to your table.', [
                    ['Tacos', 459, 'images/istockphoto-459396345-612x612.jpg', 'Main'],
                    ['Burrito', 299, 'images/AS-Burrito-vzhk-superJumbo.jpg', 'Main'],
                    ['Chimichangas', 489, 'images/chimi.jpg', 'Main'],
                    ['Churros', 159, 'images/churros.jpg', 'Dessert'],
                ]],
            ['Sushi Soul', 'sushi-soul', 'Japanese', 'images/restaurant-3.jpg', 12.9122, 79.1401,
                'Fresh and tasty sushi rolls made with the finest ingredients.', [
                    ['California Roll', 399, 'images/cr.jpg', 'Rolls'],
                    ['Salmon Sashimi', 639, 'images/1-Salmon-Sashimi-with-Ponzu-3-1-of-1.jpg', 'Sashimi'],
                    ['Temaki', 459, 'images/temaki.jpg', 'Rolls'],
                    ['Hamachi', 530, 'images/Hamachi.jpg', 'Sashimi'],
                ]],
            ['Indian Nation', 'indian-nation', 'Indian', 'images/restaurant-4.jpg', 12.9250, 79.1210,
                'Authentic Indian flavors with every bite.', [
                    ['Hyderabadi Biriyani', 299, 'images/biriyani.jpg', 'Main'],
                    ['Paratha', 35, 'images/paratha.jpg', 'Breads'],
                    ['Chicken Masala', 399, 'images/chicken.jpg', 'Main'],
                    ['Gulab Jamun', 99, 'images/gj.jpg', 'Dessert'],
                ]],
        ];

        foreach ($catalog as [$name, $slug, $cuisine, $image, $lat, $lng, $description, $items]) {
            $restaurant = Restaurant::updateOrCreate(['slug' => $slug], [
                'owner_id' => $owner->id, 'name' => $name, 'cuisine' => $cuisine, 'image' => $image,
                'latitude' => $lat, 'longitude' => $lng, 'description' => $description, 'is_open' => true,
            ]);

            foreach ($items as [$itemName, $rupees, $itemImage, $category]) {
                MenuItem::updateOrCreate(
                    ['restaurant_id' => $restaurant->id, 'name' => $itemName],
                    ['price_paise' => $rupees * 100, 'image' => $itemImage, 'category' => $category, 'is_available' => true],
                );
            }
        }

        // The original site's "10% off above Rs.500" banner, now a real server-validated coupon.
        Coupon::updateOrCreate(['code' => 'ZWIGGY10'], [
            'type' => 'percent', 'value' => 10, 'min_order_paise' => 50000, 'max_discount_paise' => 20000, 'is_active' => true,
        ]);
        Coupon::updateOrCreate(['code' => 'FLAT50'], [
            'type' => 'flat', 'value' => 5000, 'min_order_paise' => 20000, 'is_active' => true,
        ]);
    }
}
