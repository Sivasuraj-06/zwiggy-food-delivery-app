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
            'phone' => '9876543210', 'latitude' => round($this->centre()[0] + 0.0135, 6), 'longitude' => round($this->centre()[1] + 0.0175, 6), 'is_default' => true,
        ]);

        $this->seedCatalog($owner);

        // One owner login per restaurant, several couriers and the admin (see `php artisan staff:provision`).
        app(\App\Services\Staff\StaffProvisioner::class)->run();

        $this->seedCoupons();
    }

    /** The four demo restaurants and their dishes. Public so `demo:catalog` can load them without any test accounts. */
    public function seedCatalog(User $owner): void
    {
        $c = $this->centre();
        $catalog = [
            ['Italian Den', 'italian-den', 'Italian', 'italian-den', $c[0] + (0), $c[1] + (0),
                'Delicious Italian cuisine with a variety of pasta and pizza options.', [
                    ['Spaghetti & Meatball', 359, 'img/dishes/spaghetti-meatball.svg', 'Main'],
                    ['Margherita Pizza', 299, 'img/dishes/margherita-pizza.svg', 'Main'],
                    ['Cheesy Pasta', 199, 'img/dishes/cheesy-pasta.svg', 'Main'],
                    ['Tiramisu', 519, 'img/dishes/tiramisu.svg', 'Dessert'],
                ]],
            ['Mexicano', 'mexicano', 'Mexican', 'mexicano', $c[0] + (0.0515), $c[1] + (0.0265),
                'Authentic Mexican dishes that bring the flavors of Mexico to your table.', [
                    ['Tacos', 459, 'img/dishes/tacos.svg', 'Main'],
                    ['Burrito', 299, 'img/dishes/burrito.svg', 'Main'],
                    ['Chimichangas', 489, 'img/dishes/chimichangas.svg', 'Main'],
                    ['Churros', 159, 'img/dishes/churros.svg', 'Dessert'],
                ]],
            ['Sushi Soul', 'sushi-soul', 'Japanese', 'sushi-soul', $c[0] + (0.0175), $c[1] + (0.0765),
                'Fresh and tasty sushi rolls made with the finest ingredients.', [
                    ['California Roll', 399, 'img/dishes/california-roll.svg', 'Rolls'],
                    ['Salmon Sashimi', 639, 'img/dishes/salmon-sashimi.svg', 'Sashimi'],
                    ['Temaki', 459, 'img/dishes/temaki.svg', 'Rolls'],
                    ['Hamachi', 530, 'img/dishes/hamachi.svg', 'Sashimi'],
                ]],
            ['Indian Nation', 'indian-nation', 'Indian', 'indian-nation', $c[0] + (-0.0215), $c[1] + (-0.0415),
                'Authentic Indian flavors with every bite.', [
                    ['Hyderabadi Biriyani', 299, 'img/dishes/hyderabadi-biriyani.svg', 'Main'],
                    ['Paratha', 35, 'img/dishes/paratha.svg', 'Breads'],
                    ['Chicken Masala', 399, 'img/dishes/chicken-masala.svg', 'Main'],
                    ['Gulab Jamun', 99, 'img/dishes/gulab-jamun.svg', 'Dessert'],
                ]],
        ];

        foreach ($catalog as [$name, $slug, $cuisine, , $lat, $lng, $description, $items]) {
            $restaurant = Restaurant::updateOrCreate(['slug' => $slug], [
                'owner_id' => $owner->id, 'name' => $name, 'cuisine' => $cuisine, 'logo' => 'img/restaurants/'.$slug.'-logo.svg', 'image' => 'img/restaurants/'.$slug.'-cover.svg',
                'latitude' => $lat, 'longitude' => $lng, 'description' => $description, 'is_open' => true,
            ]);

            foreach ($items as [$itemName, $rupees, $itemImage, $category]) {
                MenuItem::updateOrCreate(
                    ['restaurant_id' => $restaurant->id, 'name' => $itemName],
                    ['price_paise' => $rupees * 100, 'image' => $itemImage, 'category' => $category, 'is_available' => true],
                );
            }
        }

        \App\Support\CatalogCache::bump(); // drop any cached restaurant pages that still show old pictures
    }

    public function seedCoupons(): void
    {
        // The original site's "10% off above Rs.500" banner, now a real server-validated coupon.
        Coupon::updateOrCreate(['code' => 'ZWIGGY10'], [
            'type' => 'percent', 'value' => 10, 'min_order_paise' => 50000, 'max_discount_paise' => 20000, 'is_active' => true,
        ]);
        Coupon::updateOrCreate(['code' => 'FLAT50'], [
            'type' => 'flat', 'value' => 5000, 'min_order_paise' => 20000, 'is_active' => true,
        ]);
    }

    /**
     * Where the four demo restaurants cluster. Defaults to Vellore; set ZWIGGY_DEMO_LAT and ZWIGGY_DEMO_LNG in .env
     * to place them around your own city, then run `php artisan db:seed` again.
     *
     * @return array{0: float, 1: float}
     */
    private function centre(): array
    {
        return [(float) env('ZWIGGY_DEMO_LAT', 12.9165), (float) env('ZWIGGY_DEMO_LNG', 79.1325)];
    }
}
