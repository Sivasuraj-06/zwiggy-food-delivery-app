<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class OwnerAndAdminTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_owner_manages_their_restaurant_and_menu(): void
    {
        $owner = User::factory()->role('owner')->create();
        $this->loginAs($owner);

        $created = $this->postJson('/api/v1/owner/restaurants', ['name' => 'Dosa Corner', 'cuisine' => 'Indian'])
            ->assertCreated()->assertJsonPath('data.slug', 'dosa-corner');
        $rid = $created->json('data.id');

        $itemId = $this->postJson("/api/v1/owner/restaurants/{$rid}/menu-items", ['name' => 'Masala Dosa', 'price_paise' => 8000, 'stock' => 10])
            ->assertCreated()->json('data.id');

        $this->putJson("/api/v1/owner/menu-items/{$itemId}", ['price_paise' => 9000])->assertOk()->assertJsonPath('data.price_paise', 9000);
        $this->getJson("/api/v1/owner/restaurants/{$rid}/menu-items")->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/owner/menu-items/{$itemId}")->assertNoContent();
        $this->assertSoftDeleted('menu_items', ['id' => $itemId]);
    }

    public function test_owner_cannot_touch_another_owners_restaurant_or_menu(): void
    {
        $mine = User::factory()->role('owner')->create();
        $theirs = Restaurant::factory()->create();
        $theirItem = MenuItem::factory()->create(['restaurant_id' => $theirs->id]);

        $this->loginAs($mine);
        $this->putJson("/api/v1/owner/restaurants/{$theirs->id}", ['name' => 'Hijacked'])->assertStatus(403);
        $this->deleteJson("/api/v1/owner/restaurants/{$theirs->id}")->assertStatus(403);
        $this->putJson("/api/v1/owner/menu-items/{$theirItem->id}", ['price_paise' => 100])->assertStatus(403);
        $this->postJson("/api/v1/owner/restaurants/{$theirs->id}/menu-items", ['name' => 'Spam', 'price_paise' => 500])->assertStatus(403);
    }

    public function test_customers_cannot_reach_owner_or_admin_endpoints(): void
    {
        $this->loginAs(User::factory()->create());

        $this->getJson('/api/v1/owner/restaurants')->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN_ROLE');
        $this->getJson('/api/v1/admin/analytics/summary')->assertStatus(403);
        $this->getJson('/api/v1/delivery/available')->assertStatus(403);
    }

    public function test_menu_changes_invalidate_the_public_cache(): void
    {
        [$restaurant, $item] = $this->makeShop();

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertHeader('X-Cache', 'MISS');
        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertHeader('X-Cache', 'HIT');

        $this->loginAs($restaurant->owner);
        $this->putJson("/api/v1/owner/menu-items/{$item->id}", ['name' => 'Renamed Dish'])->assertOk();

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertHeader('X-Cache', 'MISS')->assertJsonPath('data.menu.0.name', 'Renamed Dish');
    }

    public function test_admin_analytics_use_server_side_aggregation(): void
    {
        [$r1, $i1] = $this->makeShop(10000);
        [$r2, $i2] = $this->makeShop(20000);
        $this->placeOrder(User::factory()->create(), $i1)->assertCreated();   // total 10000 + 500 + 3000 = 13500
        $this->placeOrder(User::factory()->create(), $i2)->assertCreated();   // total 20000 + 1000 + 3000 = 24000
        $admin = User::factory()->role('admin')->create();

        $this->loginAs($admin);
        $summary = $this->getJson('/api/v1/admin/analytics/summary')->assertOk();

        $summary->assertJsonPath('data.orders', 2)
            ->assertJsonPath('data.revenue_paise', 37500)
            ->assertJsonPath('data.top_restaurants.0.rank', 1)
            ->assertJsonPath('data.top_restaurants.0.revenue_paise', 24000)
            ->assertJsonPath('data.top_restaurants.1.rank', 2);

        $daily = $this->getJson('/api/v1/admin/analytics/revenue-daily')->assertOk();
        $daily->assertJsonCount(1, 'data')->assertJsonPath('data.0.orders', 2)->assertJsonPath('data.0.cumulative_paise', 37500);
    }

    public function test_analytics_ignore_cancelled_and_unpaid_orders(): void
    {
        [, $item] = $this->makeShop(10000);
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');
        $this->placeOrder($customer, $item, 1, ['payment_method' => 'online'])->assertCreated();   // unpaid
        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/cancel")->assertOk();

        $this->loginAs(User::factory()->role('admin')->create());
        $this->getJson('/api/v1/admin/analytics/summary')->assertJsonPath('data.orders', 0)->assertJsonPath('data.revenue_paise', 0);
    }

    public function test_csv_export_streams_orders_and_neutralises_formula_injection(): void
    {
        $restaurant = Restaurant::factory()->create(['name' => '=HYPERLINK("http://evil")']);
        $item = MenuItem::factory()->create(['restaurant_id' => $restaurant->id]);
        $this->placeOrder(User::factory()->create(), $item)->assertCreated();

        $this->loginAs(User::factory()->role('admin')->create());
        $csv = $this->get('/api/v1/admin/export/orders.csv')->assertOk()->streamedContent();

        $this->assertStringContainsString('reference,restaurant,status', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $this->loginAs(User::factory()->role('admin')->create());

        $this->getJson('/api/v1/admin/analytics/summary?from=2026-12-10&to=2026-12-01')->assertStatus(422);
        $this->getJson('/api/v1/admin/analytics/summary?from=yesterday')->assertStatus(422);
    }
}
