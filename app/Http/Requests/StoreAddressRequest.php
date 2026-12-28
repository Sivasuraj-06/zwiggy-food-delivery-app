<?php

namespace App\Http\Requests;

class StoreAddressRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'string', 'max:30'],
            'line1' => ['required', 'string', 'max:190'],
            'line2' => ['nullable', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:80'],
            'pincode' => ['required', 'string', 'regex:/^\d{6}$/'],
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
