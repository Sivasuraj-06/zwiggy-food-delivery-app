<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class ReviewAndRecommendationTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private function deliveredOrder(User $customer, Restaurant $restaurant, MenuItem $item): int
    {
        $id = $this->placeOrder($customer, $item)->json('data.id');
        $courier = User::factory()->role('delivery')->create();

        foreach ([[$restaurant->owner, 'ACCEPTED'], [$restaurant->owner, 'PREPARING'], [$courier, 'OUT_FOR_DELIVERY'], [$courier, 'DELIVERED']] as [$actor, $to]) {
            $this->loginAs($actor);
            $this->patchJson("/api/v1/orders/{$id}/status", ['status' => $to])->assertOk();
        }

        return $id;
    }

    public function test_review_requires_a_delivered_order_and_updates_the_restaurant_average(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/review", ['rating' => 5])->assertStatus(409)->assertJsonPath('error.code', 'ORDER_NOT_DELIVERED');

        $delivered = $this->deliveredOrder($customer, $restaurant, $item);
        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$delivered}/review", ['rating' => 4, 'comment' => 'Tasty'])->assertCreated();

        $this->assertEquals(4.0, $restaurant->fresh()->avg_rating);
        $this->assertSame(1, $restaurant->fresh()->ratings_count);
        $this->getJson("/api/v1/restaurants/{$restaurant->slug}/reviews")->assertOk()->assertJsonPath('data.0.rating', 4);
    }

    public function test_an_order_can_only_be_reviewed_once_and_by_its_customer(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->deliveredOrder($customer, $restaurant, $item);

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/review", ['rating' => 5])->assertCreated();
        $this->postJson("/api/v1/orders/{$id}/review", ['rating' => 1])->assertStatus(409)->assertJsonPath('error.code', 'ALREADY_REVIEWED');

        $this->loginAs(User::factory()->create());
        $this->postJson("/api/v1/orders/{$id}/review", ['rating' => 1])->assertStatus(404);
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->deliveredOrder($customer, $restaurant, $item);

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/review", ['rating' => 6])->assertStatus(422);
    }

    public function test_frequently_ordered_with_ranks_co_purchased_items(): void
    {
        $restaurant = Restaurant::factory()->create();
        $pizza = MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Pizza']);
        $cola = MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Cola']);
        $cake = MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Cake']);

        // Two orders contain pizza+cola, one contains pizza+cake.
        foreach ([[$pizza, $cola], [$pizza, $cola], [$pizza, $cake]] as [$a, $b]) {
            $customer = User::factory()->create();
            $this->addToCart($customer, $a)->assertOk();
            $this->addToCart($customer, $b)->assertOk();
            $this->checkout($customer)->assertCreated();
        }

        $res = $this->getJson("/api/v1/menu-items/{$pizza->id}/frequently-ordered-with")->assertOk();

        $this->assertSame('Cola', $res->json('data.0.name'));
        $this->assertSame(2, $res->json('data.0.times_together'));
        $this->assertSame('Cake', $res->json('data.1.name'));
    }
}
