<?php

namespace App\Http\Requests;

class CartItemRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'menu_item_id' => ['required', 'integer', 'exists:menu_items,id,deleted_at,NULL'],
            'quantity' => ['required', 'integer', 'min:0', 'max:20'],
        ];
    }
}
