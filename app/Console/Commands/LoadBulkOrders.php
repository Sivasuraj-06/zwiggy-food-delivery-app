<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Inserts realistic volumes of historical orders so EXPLAIN plans and analytics timings mean something
 * (an optimizer on a 10-row table will happily table-scan). Rows are tagged `LT-` and removable with --purge.
 */
class LoadBulkOrders extends Command
{
    protected $signature = 'load:bulk-orders {count=20000} {--purge : delete previously generated bulk orders instead}';

    protected $description = 'Generate N historical orders (dev only) to benchmark queries and indexes.';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        if ($this->option('purge')) {
            $deleted = DB::table('orders')->where('reference', 'like', 'LT-%')->delete();   // items/history cascade
            $this->info("Purged {$deleted} bulk orders.");

            return self::SUCCESS;
        }

        $customer = User::where('email', 'customer@zwiggy.test')->first();
        $items = MenuItem::all()->groupBy('restaurant_id');
        if (! $customer || $items->isEmpty()) {
            $this->error('Run `php artisan db:seed` first.');

            return self::FAILURE;
        }

        $total = (int) $this->argument('count');
        $restaurantIds = $items->keys()->all();
        $statuses = ['DELIVERED', 'DELIVERED', 'DELIVERED', 'DELIVERED', 'CANCELLED', 'PLACED'];
        $bar = $this->output->createProgressBar($total);
        $now = now();

        foreach (array_chunk(range(1, $total), 500) as $chunk) {
            $orders = [];
            $plans = [];

            foreach ($chunk as $n) {
                $rid = $restaurantIds[array_rand($restaurantIds)];
                $lines = $items[$rid]->random(min(2, $items[$rid]->count()));
                $subtotal = 0;
                $plan = [];
                foreach ($lines as $menuItem) {
                    $qty = random_int(1, 3);
                    $plan[] = [$menuItem, $qty];
                    $subtotal += $menuItem->price_paise * $qty;
                }
                $tax = (int) round($subtotal * 0.05);
                $fee = $subtotal >= 50000 ? 0 : 3000;
                $placed = $now->copy()->subMinutes(random_int(1, 90 * 24 * 60));
                $ref = 'LT-'.strtoupper(bin2hex(random_bytes(6)));

                $orders[] = [
                    'reference' => $ref, 'user_id' => $customer->id, 'restaurant_id' => $rid,
                    'idempotency_key' => 'bulk-'.$ref, 'status' => $statuses[array_rand($statuses)],
                    'payment_method' => 'cod', 'payment_status' => 'PAID',
                    'delivery_line1' => '1 Bulk Street', 'delivery_city' => 'Vellore', 'delivery_pincode' => '632004', 'delivery_phone' => '9876543210',
                    'subtotal_paise' => $subtotal, 'discount_paise' => 0, 'tax_paise' => $tax, 'delivery_fee_paise' => $fee,
                    'total_paise' => $subtotal + $tax + $fee, 'eco_packaging' => false, 'eta_min_minutes' => 30, 'eta_max_minutes' => 45,
                    'placed_at' => $placed, 'created_at' => $placed, 'updated_at' => $placed,
                ];
                $plans[$ref] = [$plan, $placed];
            }

            DB::table('orders')->insert($orders);
            $ids = DB::table('orders')->whereIn('reference', array_keys($plans))->pluck('id', 'reference');

            $rows = [];
            foreach ($plans as $ref => [$plan, $placed]) {
                foreach ($plan as [$menuItem, $qty]) {
                    $rows[] = [
                        'order_id' => $ids[$ref], 'menu_item_id' => $menuItem->id, 'name' => $menuItem->name,
                        'unit_price_paise' => $menuItem->price_paise, 'quantity' => $qty,
                        'line_total_paise' => $menuItem->price_paise * $qty, 'created_at' => $placed, 'updated_at' => $placed,
                    ];
                }
            }
            DB::table('order_items')->insert($rows);
            $bar->advance(count($chunk));
        }

        $bar->finish();
        $this->newLine();
        $this->info("Inserted {$total} historical orders. Remove them with: php artisan load:bulk-orders --purge");

        return self::SUCCESS;
    }
}
