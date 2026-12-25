<?php

namespace App\Http\Requests;

class LoginRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Which login page the request came from. A partner account cannot sign in through the customer page and vice versa.
            'portal' => ['sometimes', 'nullable', 'in:customer,restaurant,delivery,admin'],
        ];
    }
}
