<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes chosen from `php artisan db:explain-report` run against ~53k orders (before/after in load/README.md).
 *
 * 1. Analytics revenue: full scan of orders (type=ALL). The plain placed_at index was ignored because the query also
 *    needs status and total_paise (one row lookup per match). A covering index answers it from the index alone.
 * 2. Owner kitchen queue: (restaurant_id, status) cannot return rows in id order, so MySQL examined ~17k rows
 *    and filesorted. (restaurant_id, id) lets it walk backwards and stop after LIMIT rows.
 * 3. Also-ordered-with self join: covering indexes on both sides avoid row lookups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['placed_at', 'status', 'total_paise'], 'orders_placed_at_status_total_idx');
            $table->index(['restaurant_id', 'id'], 'orders_restaurant_id_id_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['menu_item_id', 'order_id'], 'order_items_menu_item_order_idx');
            $table->index(['order_id', 'menu_item_id'], 'order_items_order_menu_item_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_placed_at_status_total_idx');
            $table->dropIndex('orders_restaurant_id_id_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_menu_item_order_idx');
            $table->dropIndex('order_items_order_menu_item_idx');
        });
    }
};
