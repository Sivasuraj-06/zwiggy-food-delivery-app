<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class OrderPlacementTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_server_computes_every_price_and_ignores_client_amounts(): void
    {
        [, $item] = $this->makeShop(10000);
        $customer = User::factory()->create();

        $this->placeOrder($customer, $item, 2, ['total_paise' => 1, 'final_cost' => 1, 'discount' => 99999])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PLACED')
            ->assertJsonPath('data.pricing.subtotal_paise', 20000)
            ->assertJsonPath('data.pricing.total_paise', 24000)
            ->assertJsonPath('data.items.0.unit_price_paise', 10000)
            ->assertJsonPath('data.eta_minutes.min', 30);

        $this->assertDatabaseHas('orders', ['total_paise' => 24000, 'user_id' => $customer->id]);
    }

    public function test_order_is_linked_to_the_user_snapshots_items_and_empties_the_cart(): void
    {
        [, $item] = $this->makeShop(10000);
        $customer = User::factory()->create();

        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->assertSame($customer->id, Order::findOrFail($id)->user_id);
        $this->assertDatabaseHas('order_items', ['order_id' => $id, 'name' => $item->name, 'unit_price_paise' => 10000]);
        $this->assertDatabaseCount('order_status_histories', 1);

        // Later price changes must not rewrite history.
        $item->update(['price_paise' => 99999]);
        $this->assertDatabaseHas('order_items', ['order_id' => $id, 'unit_price_paise' => 10000]);

        $this->getJson('/api/v1/cart')->assertJsonCount(0, 'data.items');
    }

    public function test_retrying_with_the_same_idempotency_key_returns_the_same_order(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $this->addToCart($customer, $item)->assertOk();

        $first = $this->checkout($customer, [], 'key-aaaaaaaa-0001')->assertCreated()->assertHeader('Idempotent-Replay', 'false');
        $retry = $this->checkout($customer, [], 'key-aaaaaaaa-0001')->assertOk()->assertHeader('Idempotent-Replay', 'true');

        $this->assertSame($first->json('data.id'), $retry->json('data.id'));
        $this->assertSame(1, Order::count());
    }

    public function test_idempotency_key_header_is_required(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $this->addToCart($customer, $item)->assertOk();

        $address = \App\Models\Address::factory()->create(['user_id' => $customer->id]);
        $this->postJson('/api/v1/orders', ['address_id' => $address->id, 'payment_method' => 'cod'])
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_empty_cart_cannot_be_checked_out(): void
    {
        $customer = User::factory()->create();

        $this->checkout($customer)->assertStatus(422)->assertJsonPath('error.code', 'CART_EMPTY');
    }

    public function test_another_users_address_is_rejected(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $stranger = User::factory()->create();
        $foreign = \App\Models\Address::factory()->create(['user_id' => $stranger->id]);
        $this->addToCart($customer, $item)->assertOk();

        $this->postJson('/api/v1/orders', ['address_id' => $foreign->id, 'payment_method' => 'cod'], ['Idempotency-Key' => 'key-bbbbbbbb-0001'])
            ->assertStatus(422);
    }

    public function test_stock_is_decremented_and_overselling_is_blocked_atomically(): void
    {
        [, $item] = $this->makeShop(10000, 3);
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        // Both carts are valid while stock is 3...
        $this->addToCart($alice, $item, 2)->assertOk();
        $this->addToCart($bob, $item, 2)->assertOk();

        $this->checkout($alice)->assertCreated();
        $this->assertSame(1, MenuItem::find($item->id)->stock);

        // ...but only one checkout can win. The loser gets a clean 409 and nothing is half-written.
        $this->checkout($bob)->assertStatus(409)->assertJsonPath('error.code', 'ITEM_UNAVAILABLE');
        $this->assertSame(1, MenuItem::find($item->id)->stock);
        $this->assertSame(1, Order::count());
    }

    public function test_coupon_is_applied_counted_and_a_bad_coupon_rolls_everything_back(): void
    {
        [, $item] = $this->makeShop(60000, 5);
        $coupon = Coupon::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'min_order_paise' => 50000]);
        $customer = User::factory()->create();

        $this->placeOrder($customer, $item, 1, ['coupon_code' => 'TEN'])
            ->assertCreated()
            ->assertJsonPath('data.pricing.discount_paise', 6000)
            ->assertJsonPath('data.pricing.coupon_code', 'TEN');
        $this->assertSame(1, $coupon->fresh()->used_count);

        $this->placeOrder($customer, $item, 1, ['coupon_code' => 'NOPE'])
            ->assertStatus(422)->assertJsonPath('error.code', 'COUPON_INVALID');

        $this->assertSame(1, Order::count());
        $this->assertSame(4, MenuItem::find($item->id)->stock, 'failed checkout must not consume stock');
        $this->getJson('/api/v1/cart')->assertJsonCount(1, 'data.items');   // cart survives a failed checkout
    }

    public function test_coupon_usage_limit_is_enforced(): void
    {
        [, $item] = $this->makeShop(60000);
        Coupon::factory()->create(['code' => 'ONCE', 'usage_limit' => 1]);
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->placeOrder($a, $item, 1, ['coupon_code' => 'ONCE'])->assertCreated();
        $this->placeOrder($b, $item, 1, ['coupon_code' => 'ONCE'])->assertStatus(422)->assertJsonPath('error.code', 'COUPON_EXHAUSTED');
    }

    public function test_online_orders_wait_for_payment_while_cod_orders_are_placed_immediately(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();

        $this->placeOrder($customer, $item, 1, ['payment_method' => 'online'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING_PAYMENT')
            ->assertJsonPath('data.placed_at', null);
    }

    public function test_customer_is_notified(): void
    {
        Notification::fake();
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();

        $this->placeOrder($customer, $item)->assertCreated();

        Notification::assertSentTo($customer, OrderStatusNotification::class);
    }
}
