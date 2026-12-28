<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class PartnerCourierRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'vehicle' => ['required', 'in:bike,scooter,bicycle,car'],
        ];
    }
}
