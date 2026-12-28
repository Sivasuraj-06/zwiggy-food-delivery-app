<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\Staff\PartnerService;
use Illuminate\Http\JsonResponse;

class ApplicationReviewController extends Controller
{
    public function __construct(private readonly PartnerService $partners) {}

    /** GET /admin/applications: everything waiting for a decision. */
    public function index(): JsonResponse
    {
        $restaurants = Restaurant::with('owner:id,name,email,phone')->where('approval_status', 'pending')->orderBy('id')->get()
            ->map(fn (Restaurant $r) => [
                'id' => $r->id, 'name' => $r->name, 'logo' => $r->logo, 'cuisine' => $r->cuisine, 'address' => $r->address, 'description' => $r->description,
                'applied_at' => $r->created_at?->toIso8601String(),
                'owner' => $r->owner ? ['name' => $r->owner->name, 'email' => $r->owner->email, 'phone' => $r->owner->phone] : null,
            ]);

        $couriers = User::where('role', Role::Delivery->value)->where('approval_status', 'pending')->orderBy('id')->get()
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'vehicle' => $u->vehicle,
                'applied_at' => $u->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => ['restaurants' => $restaurants, 'couriers' => $couriers]]);
    }

    public function approveRestaurant(Restaurant $restaurant): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->partners->decideRestaurant($restaurant, true)->id, 'approval_status' => 'approved']]);
    }

    public function rejectRestaurant(Restaurant $restaurant): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->partners->decideRestaurant($restaurant, false)->id, 'approval_status' => 'rejected']]);
    }

    public function approveCourier(User $user): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->partners->decideCourier($user, true)->id, 'approval_status' => 'approved']]);
    }

    public function rejectCourier(User $user): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->partners->decideCourier($user, false)->id, 'approval_status' => 'rejected']]);
    }
}
