<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Http\Controllers\Controller;
use App\Http\Requests\PartnerCourierRequest;
use App\Http\Requests\PartnerRestaurantRequest;
use App\Services\Staff\PartnerService;
use Illuminate\Http\JsonResponse;

class ApplicationController extends Controller
{
    public function __construct(private readonly PartnerService $partners) {}

    public function restaurant(PartnerRestaurantRequest $request): JsonResponse
    {
        $this->partners->applyRestaurant($request->safe()->except('logo'), $request->file('logo'));

        return response()->json(['message' => 'Application received. We will email you once it has been reviewed.'], 201);
    }

    public function courier(PartnerCourierRequest $request): JsonResponse
    {
        $this->partners->applyCourier($request->validated());

        return response()->json(['message' => 'Application received. We will email you once it has been reviewed.'], 201);
    }
}
