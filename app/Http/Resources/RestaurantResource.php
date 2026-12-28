<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'cuisine' => $this->cuisine,
            'image' => $this->image,
            'logo' => $this->logo,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'is_open' => $this->is_open,
            'approval_status' => $this->approval_status,
            'avg_rating' => $this->avg_rating,
            'ratings_count' => $this->ratings_count,
            'menu' => MenuItemResource::collection($this->whenLoaded('menuItems')),
        ];
    }
}
