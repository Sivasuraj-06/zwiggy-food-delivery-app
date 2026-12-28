<?php

namespace App\Console\Commands;

use App\Models\Address;
use App\Models\Cart;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * Prepares fixtures for the k6 scripts in /load:
 *  - N verified customers with an address and a pre-issued access token (so k6 skips the rate-limited,
 *    deliberately slow bcrypt login),
 *  - one scarce item (limited stock) for the oversell race test and one unlimited item for throughput tests.
 * Safe to re-run: it resets stock, carts and previous load-test orders.
 */
class LoadPrepare extends Command
{
    protected $signature = 'load:prepare {--users=50} {--stock=5}';

    protected $description = 'Create load-test users, tokens and a scarce menu item (never runs in production).';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $owner = User::where('email', 'owner@zwiggy.test')->first();
        if (! $owner) {
            $this->error('Run `php artisan db:seed` first (owner@zwiggy.test is missing).');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('users'));
        $stock = max(1, (int) $this->option('stock'));

        $meta = Model::unguarded(function () use ($owner, $count, $stock) {
            $restaurant = Restaurant::firstOrCreate(['slug' => 'load-test-kitchen'], [
                'owner_id' => $owner->id, 'name' => 'Load Test Kitchen', 'cuisine' => 'Loadtest',
                'description' => 'Fixture restaurant for load tests', 'is_open' => true,
                'latitude' => 12.9165, 'longitude' => 79.1325,
            ]);

            $limited = MenuItem::updateOrCreate(
                ['restaurant_id' => $restaurant->id, 'name' => 'Limited Edition Thali'],
                ['price_paise' => 10000, 'stock' => $stock, 'is_available' => true, 'category' => 'Main'],
            );
            $plenty = MenuItem::updateOrCreate(
                ['restaurant_id' => $restaurant->id, 'name' => 'Unlimited Masala Chai'],
                ['price_paise' => 2000, 'stock' => null, 'is_available' => true, 'category' => 'Drinks'],
            );

            $hash = Hash::make('password');   // hashed once, reused for every fixture user
            $users = [];

            for ($i = 1; $i <= $count; $i++) {
                $user = User::updateOrCreate(['email' => "loadtest{$i}@zwiggy.test"], [
                    'name' => "Load Tester {$i}", 'password' => $hash, 'phone' => '9876500000',
                    'role' => 'customer', 'email_verified_at' => now(), 'is_active' => true,
                ]);

                $address = Address::updateOrCreate(['user_id' => $user->id, 'label' => 'Home'], [
                    'line1' => '1 Load Street', 'city' => 'Vellore', 'pincode' => '632004',
                    'phone' => '9876500000', 'latitude' => 12.93, 'longitude' => 79.15, 'is_default' => true,
                ]);

                $user->tokens()->delete();
                $users[] = [
                    'id' => $user->id,
                    'address_id' => $address->id,
                    'token' => $user->createToken('load-test', ['*'], now()->addHours(4))->plainTextToken,
                ];
            }

            // Clean slate: old load-test orders, carts.
            $ids = array_column($users, 'id');
            Order::whereIn('user_id', $ids)->delete();
            Cart::whereIn('user_id', $ids)->get()->each(function (Cart $cart) {
                $cart->items()->delete();
                $cart->update(['restaurant_id' => null]);
            });

            return [
                'limited_item_id' => $limited->id,
                'plenty_item_id' => $plenty->id,
                'stock' => $stock,
                'user_ids' => $ids,
                'users' => $users,
            ];
        });

        $dir = base_path('load/.generated');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/tokens.json', json_encode($meta, JSON_PRETTY_PRINT));

        $this->info("Prepared {$count} users, limited item #{$meta['limited_item_id']} (stock {$stock}), unlimited item #{$meta['plenty_item_id']}.");
        $this->line('Tokens written to load/.generated/tokens.json (valid 4 hours, git-ignored).');

        return self::SUCCESS;
    }
}
