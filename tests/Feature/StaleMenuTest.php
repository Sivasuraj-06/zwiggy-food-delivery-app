<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Support\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StaleMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The default array store keeps live objects, which hides serialisation bugs. File and Redis do not.
        config(['cache.stores.array.serialize' => true]);
        Cache::purge('array');
    }

    public function test_a_cached_restaurant_page_keeps_its_dishes_on_the_second_view(): void
    {
        $restaurant = Restaurant::factory()->create();
        MenuItem::factory()->count(4)->create(['restaurant_id' => $restaurant->id, 'is_available' => true]);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk()->assertHeader('X-Cache', 'MISS')->assertJsonCount(4, 'data.menu');
        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk()->assertHeader('X-Cache', 'HIT')->assertJsonCount(4, 'data.menu');
    }

    public function test_a_stale_cached_page_with_no_dishes_is_rebuilt_from_the_database(): void
    {
        $restaurant = Restaurant::factory()->create();
        MenuItem::factory()->count(3)->create(['restaurant_id' => $restaurant->id, 'is_available' => true]);

        // Simulate the stuck state: an empty page cached under the current catalog version.
        Cache::put('catalog:v'.CatalogCache::version().':restaurant:'.$restaurant->id, ['data' => ['id' => $restaurant->id, 'menu' => []]], 600);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertOk()
            ->assertJsonCount(3, 'data.menu')
            ->assertHeader('X-Cache', 'MISS');

        // And the good page is what gets cached next.
        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk()->assertJsonCount(3, 'data.menu')->assertHeader('X-Cache', 'HIT');
    }

    public function test_a_restaurant_that_really_has_no_dishes_is_never_cached_as_empty(): void
    {
        $restaurant = Restaurant::factory()->create();

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk();
        MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'is_available' => true]);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk()->assertJsonCount(1, 'data.menu');
    }
}
