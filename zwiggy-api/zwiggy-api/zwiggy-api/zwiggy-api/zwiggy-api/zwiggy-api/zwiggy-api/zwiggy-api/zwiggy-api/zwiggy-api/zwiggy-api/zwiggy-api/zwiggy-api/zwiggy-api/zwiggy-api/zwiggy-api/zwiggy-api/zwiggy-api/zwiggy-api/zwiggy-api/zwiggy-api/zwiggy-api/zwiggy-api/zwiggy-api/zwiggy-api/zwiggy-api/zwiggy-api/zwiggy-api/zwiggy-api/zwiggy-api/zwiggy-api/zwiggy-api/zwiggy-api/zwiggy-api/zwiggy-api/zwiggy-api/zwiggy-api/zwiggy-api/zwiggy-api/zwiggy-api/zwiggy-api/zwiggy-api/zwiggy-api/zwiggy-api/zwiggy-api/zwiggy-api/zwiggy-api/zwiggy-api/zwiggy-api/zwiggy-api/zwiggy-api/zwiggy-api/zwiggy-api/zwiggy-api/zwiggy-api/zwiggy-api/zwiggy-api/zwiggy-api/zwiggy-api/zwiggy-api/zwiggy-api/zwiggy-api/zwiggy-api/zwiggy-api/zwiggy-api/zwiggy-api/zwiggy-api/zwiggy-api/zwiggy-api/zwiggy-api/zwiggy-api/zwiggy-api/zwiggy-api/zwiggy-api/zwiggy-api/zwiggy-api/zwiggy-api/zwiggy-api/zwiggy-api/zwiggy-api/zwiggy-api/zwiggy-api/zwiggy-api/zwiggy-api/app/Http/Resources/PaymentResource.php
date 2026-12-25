<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'provider_order_id' => $this->provider_order_id,
            'amount_paise' => $this->amount_paise,
            'currency' => $this->currency,
            'status' => $this->status->value,
        ];
    }
}
