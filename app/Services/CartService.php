<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\MenuItem;
use App\Models\User;
use App\Support\Quote;
use Illuminate\Support\Facades\DB;

class CartService
{
    public function __construct(private readonly PricingService $pricing) {}

    public function forUser(User $user): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        return $cart->load('items.menuItem');
    }

    /** Set an item's quantity (0 removes it). A cart holds items from one restaurant only. */
    public function setItem(User $user, int $menuItemId, int $quantity): Cart
    {
        return DB::transaction(function () use ($user, $menuItemId, $quantity) {
            $cart = Cart::firstOrCreate(['user_id' => $user->id]);
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();

            if ($quantity === 0) {
                $cart->items()->where('menu_item_id', $menuItemId)->delete();
            } else {
                $item = MenuItem::with('restaurant')->find($menuItemId);

                if (! $item || ! $item->restaurant || ! $item->restaurant->is_open || $item->restaurant->approval_status !== 'approved' || ! $item->canFulfil($quantity)) {
                    throw ApiException::conflict('ITEM_UNAVAILABLE', 'This item is unavailable or out of stock.');
                }

                if ($cart->restaurant_id !== null && $cart->restaurant_id !== $item->restaurant_id && $cart->items()->exists()) {
                    throw ApiException::conflict(
                        'CART_RESTAURANT_CONFLICT',
                        'Your cart contains items from another restaurant. Clear it first.',
                    );
                }

                $cart->restaurant_id = $item->restaurant_id;
                $cart->save();
                $cart->items()->updateOrCreate(['menu_item_id' => $menuItemId], ['quantity' => $quantity]);
            }

            if (! $cart->items()->exists()) {
                $cart->update(['restaurant_id' => null]);
            }

            return $cart->load('items.menuItem');
        }, 3); // retry on deadlock (checkout and cart writes can collide on the same menu item)
    }

    public function clear(User $user): void
    {
        $cart = Cart::where('user_id', $user->id)->first();
        if ($cart) {
            $cart->items()->delete();
            $cart->update(['restaurant_id' => null]);
        }
    }

    public function subtotal(Cart $cart): int
    {
        return (int) $cart->items->sum(fn ($i) => $i->menuItem->price_paise * $i->quantity);
    }

    public function quote(Cart $cart, ?string $couponCode = null): Quote
    {
        return $this->pricing->quote($this->subtotal($cart), $couponCode);
    }
}
