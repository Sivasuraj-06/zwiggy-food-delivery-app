<?php

namespace App\Console\Commands;

use App\Models\Cart;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Removes everything the load-test tooling created, so the real catalogue has no fixture data in it:
 * the "Load Test Kitchen" restaurant and its menu, the loadtestN@zwiggy.test users, their carts, addresses,
 * tokens and orders (order items, history and payments go with the orders).
 */
class LoadCleanup extends Command
{
    protected $signature = 'load:cleanup {--force : Also run in production}';

    protected $description = 'Delete load-test fixtures (Load Test Kitchen, loadtest users and their orders).';

    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Refusing to run in production without --force.');

            return self::FAILURE;
        }

        $summary = DB::transaction(function () {
            $userIds = User::where('email', 'like', 'loadtest%@zwiggy.test')->pluck('id');
            $restaurantIds = Restaurant::where('slug', 'load-test-kitchen')->pluck('id');

            // Orders placed by fixture users, or against the fixture restaurant (by anyone), go first:
            // orders.user_id and orders.restaurant_id are RESTRICT foreign keys on purpose.
            $orders = Order::where(fn ($q) => $q->whereIn('user_id', $userIds)->orWhereIn('restaurant_id', $restaurantIds))
                ->pluck('id');

            foreach ($orders->chunk(1000) as $chunk) {
                Order::whereIn('id', $chunk)->delete();
            }

            Cart::whereIn('user_id', $userIds)->get()->each(fn (Cart $cart) => $cart->items()->delete());
            Cart::whereIn('user_id', $userIds)->orWhereIn('restaurant_id', $restaurantIds)->delete();

            $items = MenuItem::withTrashed()->whereIn('restaurant_id', $restaurantIds)->forceDelete();
            $restaurants = Restaurant::withTrashed()->whereIn('id', $restaurantIds)->forceDelete();

            foreach ($userIds as $id) {
                User::whereKey($id)->first()?->tokens()->delete();
            }
            $users = User::whereIn('id', $userIds)->delete();

            return ['orders' => $orders->count(), 'items' => $items, 'restaurants' => $restaurants, 'users' => $users];
        });

        File::delete(base_path('load/.generated/tokens.json'));

        $this->info("Removed {$summary['restaurants']} restaurant(s), {$summary['items']} menu item(s), {$summary['users']} user(s), {$summary['orders']} order(s).");

        return self::SUCCESS;
    }
}
