<?php

namespace App\Http\Requests;

class MenuItemRequest extends ApiRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['sometimes', 'string', 'max:60'],
            'price_paise' => [$required, 'integer', 'min:100', 'max:10000000'],
            'image' => ['nullable', 'string', 'max:255'],
            'is_available' => ['sometimes', 'boolean'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
