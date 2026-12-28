<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MenuItem> */
class MenuItemFactory extends Factory
{
    protected $model = MenuItem::class;

    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'category' => 'Main',
            'price_paise' => fake()->numberBetween(5000, 60000),
            'is_available' => true,
            'stock' => null,
        ];
    }
}
