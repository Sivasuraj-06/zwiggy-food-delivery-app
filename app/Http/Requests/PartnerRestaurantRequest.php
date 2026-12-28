<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class PartnerRestaurantRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'owner_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'restaurant_name' => ['required', 'string', 'max:120'],
            'cuisine' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'description' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=120,min_height=120,max_width=10000,max_height=10000'],
        ];
    }
}
