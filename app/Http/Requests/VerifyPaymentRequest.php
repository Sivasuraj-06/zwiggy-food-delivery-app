<?php

namespace App\Http\Requests;

class VerifyPaymentRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'provider_order_id' => ['required', 'string', 'max:100'],
            'provider_payment_id' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:200'],
        ];
    }
}
