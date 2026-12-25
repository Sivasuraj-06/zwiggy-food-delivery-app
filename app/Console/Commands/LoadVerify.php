<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * After a k6 run, checks the database invariants that concurrency can break.
 * Exit code 1 on any violation, so it can gate CI or a demo.
 */
class LoadVerify extends Command
{
    protected $signature = 'load:verify';

    protected $description = 'Verify no overselling, consistent totals and no duplicate orders after a load test.';

    public function handle(): int
    {
        $file = base_path('load/.generated/tokens.json');
        if (! File::exists($file)) {
            $this->error('Run `php artisan load:prepare` first.');

            return self::FAILURE;
        }

        $meta = json_decode(File::get($file), true);
        $failures = 0;

        // 1. The scarce item must never be sold beyond its initial stock.
        $sold = (int) OrderItem::where('menu_item_id', $meta['limited_item_id'])
            ->whereHas('order', fn ($q) => $q->where('status', '!=', 'CANCELLED')->whereIn('user_id', $meta['user_ids']))
            ->sum('quantity');
        $remaining = (int) MenuItem::whereKey($meta['limited_item_id'])->value('stock');

        $this->line("Limited item: initial stock {$meta['stock']}, sold {$sold}, remaining {$remaining}");
        $failures += $this->check($sold <= $meta['stock'], 'Not oversold (sold <= initial stock)');
        $failures += $this->check($sold + $remaining === $meta['stock'], 'Stock ledger balances (sold + remaining = initial)');

        // 2. Every order's total must equal the sum of its parts, and its lines must add up to the subtotal.
        $badTotals = DB::table('orders')
            ->whereIn('user_id', $meta['user_ids'])
            ->whereRaw('total_paise <> subtotal_paise - discount_paise + tax_paise + delivery_fee_paise')
            ->count();
        $failures += $this->check($badTotals === 0, "Order totals consistent ({$badTotals} bad)");

        $badLines = DB::table('orders as o')
            ->join('order_items as i', 'i.order_id', '=', 'o.id')
            ->whereIn('o.user_id', $meta['user_ids'])
            ->select('o.id', 'o.subtotal_paise')
            ->groupBy('o.id', 'o.subtotal_paise')
            ->havingRaw('SUM(i.line_total_paise) <> o.subtotal_paise')
            ->get()->count();
        $failures += $this->check($badLines === 0, "Order lines add up to subtotals ({$badLines} bad)");

        // 3. No duplicate idempotency keys per user (the unique index should make this impossible).
        $dupes = DB::table('orders')
            ->select('user_id', 'idempotency_key')
            ->whereIn('user_id', $meta['user_ids'])
            ->groupBy('user_id', 'idempotency_key')
            ->havingRaw('COUNT(*) > 1')
            ->get()->count();
        $failures += $this->check($dupes === 0, "No duplicate idempotency keys ({$dupes} dupes)");

        $this->line('Load-test orders in database: '.Order::whereIn('user_id', $meta['user_ids'])->count());
        $failures === 0 ? $this->info('ALL INVARIANTS HOLD') : $this->error("{$failures} invariant(s) violated");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function check(bool $ok, string $label): int
    {
        $ok ? $this->info("  PASS  {$label}") : $this->error("  FAIL  {$label}");

        return $ok ? 0 : 1;
    }
}
