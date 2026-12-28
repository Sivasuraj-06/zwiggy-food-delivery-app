<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id', 'label', 'line1', 'line2', 'city', 'pincode', 'phone', 'latitude', 'longitude', 'is_default',
        ]);
    }
}
