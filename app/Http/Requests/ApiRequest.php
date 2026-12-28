<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Base class: authorization is handled by middleware/policies, so FormRequests only validate. */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
