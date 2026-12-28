<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Restaurant;
use App\Models\User;

class RestaurantPolicy
{
    public function manage(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRole(Role::Admin) || $restaurant->owner_id === $user->id;
    }
}
