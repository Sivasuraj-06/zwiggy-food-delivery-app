<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurants_are_paginated_and_filterable(): void
    {
        Restaurant::factory()->count(5)->create(['cuisine' => 'Italian']);
        Restaurant::factory()->count(2)->create(['cuisine' => 'Mexican']);

        $this->getJson('/api/v1/restaurants?per_page=3')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 7)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/v1/restaurants?cuisine=Mexican')->assertJsonPath('meta.total', 2);
    }

    public function test_search_matches_name_or_cuisine(): void
    {
        $this->skipIfFulltextCannotSeeUncommittedRows();

        Restaurant::factory()->create(['name' => 'Pasta Palace', 'cuisine' => 'Italian']);
        Restaurant::factory()->create(['name' => 'Taco Town', 'cuisine' => 'Mexican']);

        $this->getJson('/api/v1/restaurants?q=pasta')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Pasta Palace');
        $this->getJson('/api/v1/restaurants?q=mexican')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Taco Town');
    }

    public function test_search_input_cannot_inject_operators(): void
    {
        Restaurant::factory()->create(['name' => 'Safe Place']);

        // Operators/wildcards are stripped, so this behaves like the plain word search and never errors.
        $this->getJson('/api/v1/restaurants?q='.urlencode('%" OR 1=1 -- +*'))->assertOk();
    }

    public function test_list_is_cached_and_invalidated_by_catalog_writes(): void
    {
        Restaurant::factory()->create();

        $this->getJson('/api/v1/restaurants')->assertHeader('X-Cache', 'MISS');
        $this->getJson('/api/v1/restaurants')->assertHeader('X-Cache', 'HIT');

        Restaurant::factory()->create();   // saved event bumps the catalog version

        $this->getJson('/api/v1/restaurants')->assertHeader('X-Cache', 'MISS')->assertJsonPath('meta.total', 2);
    }

    public function test_detail_by_slug_lists_only_available_items_without_exposing_stock(): void
    {
        $restaurant = Restaurant::factory()->create();
        MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Visible Dish', 'stock' => 7]);
        MenuItem::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Hidden Dish', 'is_available' => false]);

        $res = $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk();

        $res->assertJsonCount(1, 'data.menu')->assertJsonPath('data.menu.0.name', 'Visible Dish');
        $this->assertArrayNotHasKey('stock', $res->json('data.menu.0'));
    }

    public function test_dish_search_only_returns_orderable_dishes(): void
    {
        $this->skipIfFulltextCannotSeeUncommittedRows();

        $open = Restaurant::factory()->create();
        $closed = Restaurant::factory()->create(['is_open' => false]);
        MenuItem::factory()->create(['restaurant_id' => $open->id, 'name' => 'Margherita Pizza']);
        MenuItem::factory()->create(['restaurant_id' => $closed->id, 'name' => 'Closed Pizza']);

        $this->getJson('/api/v1/menu-items/search?q=pizza')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_invalid_query_parameters_are_rejected(): void
    {
        $this->getJson('/api/v1/restaurants?per_page=500')->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->getJson('/api/v1/restaurants?sort=price')->assertStatus(422);
    }

    /** InnoDB FULLTEXT indexes only see committed rows, and RefreshDatabase keeps each test inside one transaction. */
    private function skipIfFulltextCannotSeeUncommittedRows(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->markTestSkipped('InnoDB FULLTEXT ignores uncommitted rows; the LIKE fallback is what this test covers.');
        }
    }
}
