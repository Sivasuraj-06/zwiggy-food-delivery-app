<?php

namespace App\Http\Requests;

class RefreshRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['refresh_token' => ['required', 'string', 'size:64']];
    }
}
