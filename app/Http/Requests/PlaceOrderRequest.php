<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class PlaceOrderRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_\-]{8,100}$/'],
            'address_id' => ['required', 'integer', Rule::exists('addresses', 'id')->where('user_id', $this->user()->id)],
            'payment_method' => ['required', Rule::in(['cod', 'online'])],
            'coupon_code' => ['nullable', 'string', 'max:32'],
            'eco_packaging' => ['nullable', 'boolean'],
        ];
    }

    /** The Idempotency-Key header is validated together with the body. */
    public function validationData(): array
    {
        return array_merge($this->all(), ['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function messages(): array
    {
        return ['idempotency_key.required' => 'The Idempotency-Key header is required.'];
    }
}
