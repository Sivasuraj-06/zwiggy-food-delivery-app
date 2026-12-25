<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class CartTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_adding_items_shows_a_server_computed_price_preview(): void
    {
        [, $item] = $this->makeShop(10000);
        $user = User::factory()->create();

        $this->addToCart($user, $item, 2)
            ->assertOk()
            ->assertJsonPath('data.items.0.line_total_paise', 20000)
            ->assertJsonPath('data.pricing.subtotal_paise', 20000)
            ->assertJsonPath('data.pricing.tax_paise', 1000)
            ->assertJsonPath('data.pricing.total_paise', 24000);   // 20000 + 1000 GST + 3000 delivery
    }

    public function test_setting_quantity_to_zero_removes_the_item(): void
    {
        [, $item] = $this->makeShop();
        $user = User::factory()->create();

        $this->addToCart($user, $item, 1)->assertOk();
        $this->addToCart($user, $item, 0)->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.restaurant_id', null);
    }

    public function test_cart_holds_one_restaurant_at_a_time(): void
    {
        [, $a] = $this->makeShop();
        [, $b] = $this->makeShop();
        $user = User::factory()->create();

        $this->addToCart($user, $a)->assertOk();
        $this->addToCart($user, $b)->assertStatus(409)->assertJsonPath('error.code', 'CART_RESTAURANT_CONFLICT');

        $this->deleteJson('/api/v1/cart')->assertNoContent();
        $this->addToCart($user, $b)->assertOk();
    }

    public function test_unavailable_or_oversized_requests_are_rejected(): void
    {
        [$restaurant, $item] = $this->makeShop(10000, 2);
        $off = MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'is_available' => false]);
        $user = User::factory()->create();

        $this->addToCart($user, $off)->assertStatus(409)->assertJsonPath('error.code', 'ITEM_UNAVAILABLE');
        $this->addToCart($user, $item, 3)->assertStatus(409);                 // only 2 in stock
        $this->addToCart($user, $item, 21)->assertStatus(422);                // max 20 per line
    }

    public function test_coupon_preview_applies_discount_server_side(): void
    {
        [, $item] = $this->makeShop(60000);
        Coupon::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'min_order_paise' => 50000]);
        $user = User::factory()->create();
        $this->addToCart($user, $item)->assertOk();

        $this->getJson('/api/v1/cart?coupon_code=ten')
            ->assertOk()
            ->assertJsonPath('data.pricing.discount_paise', 6000)
            ->assertJsonPath('data.pricing.coupon_code', 'TEN');
    }

    public function test_only_customers_have_carts(): void
    {
        $this->loginAs(User::factory()->role('owner')->create());

        $this->getJson('/api/v1/cart')->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN_ROLE');
    }
}
