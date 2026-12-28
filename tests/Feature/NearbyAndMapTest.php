<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use App\Support\Geo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class NearbyAndMapTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private function at(string $name, ?float $lat, ?float $lng, array $extra = []): Restaurant
    {
        return Restaurant::factory()->create(['name' => $name, 'latitude' => $lat, 'longitude' => $lng] + $extra);
    }

    public function test_distance_is_computed_with_the_haversine_formula(): void
    {
        $this->assertEqualsWithDelta(0.0, Geo::km(12.9, 79.1, 12.9, 79.1), 0.001);
        // One degree of latitude is about 111 km.
        $this->assertEqualsWithDelta(111.2, Geo::km(12.0, 79.0, 13.0, 79.0), 0.5);
        $this->assertSame(1, Geo::minutes(0.1));
        $this->assertSame(25, Geo::minutes(10.0));
    }

    public function test_restaurants_can_be_listed_nearest_first_with_their_distance(): void
    {
        $near = $this->at('Near', 12.9170, 79.1330);
        $mid = $this->at('Mid', 12.9670, 79.1330);   // about 5.6 km north
        $far = $this->at('Far', 13.1000, 79.1330);   // about 20 km north
        $nowhere = $this->at('Nowhere', null, null);

        $res = $this->getJson('/api/v1/restaurants?lat=12.917&lng=79.133&sort=distance')->assertOk();
        $this->assertSame([$near->id, $mid->id, $far->id, $nowhere->id], array_column($res->json('data'), 'id'));
        $this->assertLessThan(1, $res->json('data.0.distance_km'));
        $this->assertEqualsWithDelta(5.6, $res->json('data.1.distance_km'), 0.3);
        $this->assertNull($res->json('data.3.distance_km'));
    }

    public function test_a_radius_hides_far_restaurants_and_those_without_a_location(): void
    {
        $near = $this->at('Near', 12.9170, 79.1330);
        $mid = $this->at('Mid', 12.9670, 79.1330);
        $this->at('Far', 13.1000, 79.1330);
        $this->at('Nowhere', null, null);

        $res = $this->getJson('/api/v1/restaurants?lat=12.917&lng=79.133&sort=distance&radius_km=10')->assertOk();
        $this->assertSame([$near->id, $mid->id], array_column($res->json('data'), 'id'));
        $res->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/restaurants?lat=12.917&lng=79.133&sort=distance&radius_km=2')->assertJsonPath('meta.total', 1);
    }

    public function test_the_plain_list_is_unchanged_and_has_no_distance(): void
    {
        $this->at('Anywhere', 12.9, 79.1);

        $res = $this->getJson('/api/v1/restaurants')->assertOk();
        $this->assertArrayNotHasKey('distance_km', $res->json('data.0'));
        $this->assertArrayHasKey('latitude', $res->json('data.0'));
    }

    public function test_location_parameters_are_validated(): void
    {
        $this->getJson('/api/v1/restaurants?sort=distance')->assertStatus(422);
        $this->getJson('/api/v1/restaurants?lat=12.9')->assertStatus(422);
        $this->getJson('/api/v1/restaurants?lat=95&lng=79')->assertStatus(422);
        $this->getJson('/api/v1/restaurants?lat=12.9&lng=79&radius_km=0')->assertStatus(422);
    }

    public function test_the_tracking_snapshot_has_what_a_map_needs(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $courier = User::factory()->role('delivery')->create();

        $id = $this->placeOrder($customer, $item)->json('data.id');
        $this->loginAs($restaurant->owner);
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'ACCEPTED'])->assertOk();
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'PREPARING'])->assertOk();
        $this->loginAs($courier);
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'OUT_FOR_DELIVERY'])->assertOk();
        $this->postJson("/api/v1/delivery/orders/{$id}/location", ['latitude' => 12.9250, 'longitude' => 79.1400])->assertCreated();

        $this->loginAs($customer);
        $res = $this->getJson("/api/v1/orders/{$id}/tracking")->assertOk();
        $res->assertJsonPath('data.restaurant.latitude', 12.9165)
            ->assertJsonPath('data.destination.latitude', 12.93)
            ->assertJsonPath('data.courier_location.latitude', 12.925);
        $this->assertGreaterThan(0, $res->json('data.courier_distance_km'));
        $this->assertGreaterThanOrEqual(1, $res->json('data.courier_minutes_away'));

        // The order itself carries the same coordinates for a map shown before the courier moves.
        $this->getJson("/api/v1/orders/{$id}")
            ->assertJsonPath('data.restaurant.latitude', 12.9165)
            ->assertJsonPath('data.delivery.latitude', 12.93);
    }

    public function test_tracking_without_a_courier_point_has_no_distance(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->loginAs($customer);
        $this->getJson("/api/v1/orders/{$id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.courier_location', null)
            ->assertJsonPath('data.courier_distance_km', null);
    }
}
