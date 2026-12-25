<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Address> */
class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => 'Home',
            'line1' => fake()->streetAddress(),
            'city' => 'Vellore',
            'pincode' => '632004',
            'phone' => '9'.fake()->numerify('#########'),
            'latitude' => 12.9300,
            'longitude' => 79.1500,
            'is_default' => true,
        ];
    }
}
