<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CartItemRequest;
use App\Models\Cart;
use App\Services\CartService;
use App\Support\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    /** GET /cart?coupon_code=ZWIGGY10 : cart contents with a live server-computed price preview. */
    public function show(Request $request): JsonResponse
    {
        $request->validate(['coupon_code' => ['nullable', 'string', 'max:32']]);

        return $this->payload($this->carts->forUser($request->user()), $request->query('coupon_code'));
    }

    public function setItem(CartItemRequest $request): JsonResponse
    {
        $cart = $this->carts->setItem($request->user(), $request->integer('menu_item_id'), $request->integer('quantity'));

        return $this->payload($cart, null);
    }

    public function destroy(Request $request): Response
    {
        $this->carts->clear($request->user());

        return response()->noContent();
    }

    private function payload(Cart $cart, ?string $coupon): JsonResponse
    {
        $items = $cart->items->map(fn ($i) => [
            'menu_item_id' => $i->menu_item_id,
            'name' => $i->menuItem->name,
            'unit_price_paise' => $i->menuItem->price_paise,
            'quantity' => $i->quantity,
            'line_total_paise' => $i->menuItem->price_paise * $i->quantity,
        ])->values();

        $pricing = $items->isEmpty() ? new Quote(0, 0, 0, 0, 0) : $this->carts->quote($cart, $coupon);

        return response()->json(['data' => [
            'restaurant_id' => $cart->restaurant_id,
            'items' => $items,
            'pricing' => $pricing->toArray(),
        ]]);
    }
}
