<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('restaurant_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 32)->nullable();

            // Client-supplied key making POST /orders safe to retry. Unique per user.
            $table->string('idempotency_key', 100);

            $table->string('status', 20)->index();
            $table->string('payment_method', 10);
            $table->string('payment_status', 20)->default('PENDING');

            // Delivery address is snapshotted: later edits to the address book must not rewrite history.
            $table->string('delivery_line1');
            $table->string('delivery_line2')->nullable();
            $table->string('delivery_city', 80);
            $table->string('delivery_pincode', 10);
            $table->string('delivery_phone', 15);
            $table->decimal('delivery_latitude', 10, 7)->nullable();
            $table->decimal('delivery_longitude', 10, 7)->nullable();

            $table->unsignedInteger('subtotal_paise');
            $table->unsignedInteger('discount_paise')->default(0);
            $table->unsignedInteger('tax_paise')->default(0);
            $table->unsignedInteger('delivery_fee_paise')->default(0);
            $table->unsignedInteger('total_paise');

            $table->boolean('eco_packaging')->default(false);
            $table->unsignedSmallInteger('eta_min_minutes');
            $table->unsignedSmallInteger('eta_max_minutes');

            $table->timestamp('placed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['restaurant_id', 'status']);
            $table->index('placed_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');                         // snapshot
            $table->unsignedInteger('unit_price_paise');    // snapshot
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('line_total_paise');
            $table->timestamps();

            $table->index('menu_item_id');
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();   // null = system
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index('order_id');
        });

        Schema::create('order_tracking_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamp('recorded_at');

            $table->index(['order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tracking_points');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
