<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /** Who may see an order: its customer, the owner of its restaurant, its delivery partner, or an admin. */
    public function view(User $user, Order $order): bool
    {
        return match ($user->role) {
            Role::Admin => true,
            Role::Customer => $order->user_id === $user->id,
            Role::Owner => $order->restaurant->owner_id === $user->id,
            // A courier may see its own orders, plus unclaimed orders that are ready to be picked up.
            Role::Delivery => $order->delivery_partner_id === $user->id
                || ($order->delivery_partner_id === null && $order->status === OrderStatus::Preparing),
            default => false,
        };
    }
}
