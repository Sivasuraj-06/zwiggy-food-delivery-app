<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class StaffController extends Controller
{
    /** GET /admin/staff: every restaurant with its owner, plus the couriers. */
    public function __invoke(): JsonResponse
    {
        $restaurants = Restaurant::with('owner:id,name,email')->orderBy('name')->get()->map(fn (Restaurant $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'cuisine' => $r->cuisine,
            'is_open' => (bool) $r->is_open,
            'approval_status' => $r->approval_status,
            'owner' => $r->owner ? ['id' => $r->owner->id, 'name' => $r->owner->name, 'email' => $r->owner->email] : null,
        ]);

        $couriers = User::where('role', Role::Delivery->value)->orderBy('name')->get(['id', 'name', 'email', 'is_active', 'approval_status', 'vehicle'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_active' => (bool) $u->is_active, 'approval_status' => $u->approval_status, 'vehicle' => $u->vehicle]);

        return response()->json(['data' => ['restaurants' => $restaurants, 'couriers' => $couriers]]);
    }
}
