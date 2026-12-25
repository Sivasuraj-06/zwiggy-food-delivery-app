<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MenuItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurant_id' => $this->restaurant_id,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'price_paise' => $this->price_paise,
            'image' => $this->image,
            // Never expose raw stock counts publicly: just whether it can be ordered right now.
            'in_stock' => $this->is_available && ($this->stock === null || $this->stock > 0),
            'restaurant' => $this->whenLoaded('restaurant', fn () => ['id' => $this->restaurant->id, 'name' => $this->restaurant->name]),
        ];
    }
}
