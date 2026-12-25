<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prints EXPLAIN for the app's hot queries (MySQL). Run it before and after adding an index to get
 * quotable evidence: `type` (ALL = full scan), `key` (index used) and `rows` (estimated rows examined).
 */
class ExplainReport extends Command
{
    protected $signature = 'db:explain-report';

    protected $description = 'EXPLAIN the hottest queries so index decisions are backed by evidence (MySQL only).';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->error('EXPLAIN output is only meaningful on MySQL.');

            return self::FAILURE;
        }

        $from = now()->subDays(30)->toDateTimeString();
        $to = now()->toDateTimeString();

        $queries = [
            'Restaurant list (open, by rating)' => ['SELECT * FROM restaurants WHERE deleted_at IS NULL AND is_open = 1 ORDER BY avg_rating DESC, id LIMIT 12', []],
            'Restaurant search (FULLTEXT)' => ["SELECT * FROM restaurants WHERE deleted_at IS NULL AND MATCH(restaurants.name, restaurants.description, restaurants.cuisine) AGAINST ('+pizza*' IN BOOLEAN MODE)", []],
            'Dish search (FULLTEXT)' => ["SELECT * FROM menu_items WHERE deleted_at IS NULL AND MATCH(menu_items.name, menu_items.description) AGAINST ('+biriyani*' IN BOOLEAN MODE)", []],
            'Menu of a restaurant' => ['SELECT * FROM menu_items WHERE restaurant_id = 1 AND is_available = 1 AND deleted_at IS NULL ORDER BY category, id', []],
            'Customer order history' => ['SELECT * FROM orders WHERE user_id = 3 ORDER BY id DESC LIMIT 15', []],
            'Owner kitchen queue' => ["SELECT * FROM orders WHERE restaurant_id IN (1) AND status <> 'PENDING_PAYMENT' ORDER BY id DESC LIMIT 20", []],
            'Courier available orders' => ["SELECT * FROM orders WHERE status = 'PREPARING' AND delivery_partner_id IS NULL ORDER BY id LIMIT 20", []],
            'Analytics: revenue by day' => ["SELECT DATE(placed_at) d, COUNT(*), SUM(total_paise) FROM orders WHERE status NOT IN ('CANCELLED','PENDING_PAYMENT') AND placed_at BETWEEN ? AND ? GROUP BY DATE(placed_at)", [$from, $to]],
            'Analytics: top restaurants' => ["SELECT r.id, SUM(o.total_paise) FROM orders o JOIN restaurants r ON r.id = o.restaurant_id WHERE o.status NOT IN ('CANCELLED','PENDING_PAYMENT') AND o.placed_at BETWEEN ? AND ? GROUP BY r.id", [$from, $to]],
            'Also-ordered-with (self join)' => ['SELECT b.menu_item_id, COUNT(*) FROM order_items a JOIN order_items b ON b.order_id = a.order_id AND b.menu_item_id <> a.menu_item_id WHERE a.menu_item_id = 2 GROUP BY b.menu_item_id', []],
        ];

        $rowCount = DB::table('orders')->count();
        $this->info("orders table: {$rowCount} rows (use `load:bulk-orders` for realistic volume)");

        foreach ($queries as $label => [$sql, $bindings]) {
            $this->newLine();
            $this->line("<options=bold>{$label}</>");
            $rows = array_map(fn ($r) => (array) $r, DB::select('EXPLAIN '.$sql, $bindings));

            $this->table(['table', 'type', 'key', 'rows', 'Extra'], array_map(fn ($r) => [
                $r['table'] ?? '', $r['type'] ?? '', $r['key'] ?? 'NULL', $r['rows'] ?? '', $r['Extra'] ?? '',
            ], $rows));
        }

        $this->newLine();
        $this->line('Read it as: type=ALL means a full table scan; key=NULL means no index used; high `rows` on a hot path is the thing to fix.');

        return self::SUCCESS;
    }
}
