<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'restaurant' => $this->whenLoaded('restaurant', fn () => ['id' => $this->restaurant->id, 'name' => $this->restaurant->name, 'cuisine' => $this->restaurant->cuisine, 'latitude' => $this->restaurant->latitude, 'longitude' => $this->restaurant->longitude]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'name' => $i->name,
                'quantity' => $i->quantity,
                'unit_price_paise' => $i->unit_price_paise,
                'line_total_paise' => $i->line_total_paise,
            ])),
            'pricing' => [
                'currency' => config('zwiggy.currency'),
                'subtotal_paise' => $this->subtotal_paise,
                'discount_paise' => $this->discount_paise,
                'tax_paise' => $this->tax_paise,
                'delivery_fee_paise' => $this->delivery_fee_paise,
                'total_paise' => $this->total_paise,
                'coupon_code' => $this->coupon_code,
            ],
            'delivery' => [
                'line1' => $this->delivery_line1,
                'line2' => $this->delivery_line2,
                'city' => $this->delivery_city,
                'pincode' => $this->delivery_pincode,
                'phone' => $this->delivery_phone,
                'latitude' => $this->delivery_latitude,
                'longitude' => $this->delivery_longitude,
            ],
            'eco_packaging' => $this->eco_packaging,
            'eta_minutes' => ['min' => $this->eta_min_minutes, 'max' => $this->eta_max_minutes],
            'placed_at' => $this->placed_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'history' => $this->whenLoaded('histories', fn () => $this->histories->map(fn ($h) => [
                'from' => $h->from_status,
                'to' => $h->to_status,
                'note' => $h->note,
                'at' => $h->created_at?->toIso8601String(),
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
