<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\Outbox\Outbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private readonly PricingService $pricing, private readonly Outbox $outbox) {}

    /**
     * Turn the user's server-side cart into an order, atomically.
     *
     * Safety properties:
     *  - prices come from the DB, never from the client;
     *  - menu rows are locked (in id order, to avoid deadlocks) so stock can't oversell;
     *  - order, items, stock, coupon usage, audit row and cart clearing commit or roll back together;
     *  - the (user_id, idempotency_key) unique index makes retries and double-clicks safe.
     *
     * @param  array{address_id:int, payment_method:string, coupon_code?:?string, eco_packaging?:bool}  $data
     * @return array{0: Order, 1: bool} [order, wasCreated]
     */
    public function place(User $user, array $data, string $idempotencyKey): array
    {
        $existing = $this->findByKey($user, $idempotencyKey);
        if ($existing) {
            return [$existing, false];
        }

        try {
            $order = DB::transaction(fn () => $this->create($user, $data, $idempotencyKey), 3); // 3 attempts: retried only on deadlock
        } catch (UniqueConstraintViolationException) {
            // Lost a race with a concurrent request carrying the same key: return the winner's order.
            return [$this->findByKey($user, $idempotencyKey) ?? throw ApiException::conflict('IDEMPOTENCY_CONFLICT', 'Request already in progress.'), false];
        }

        return [$order, true];
    }

    /** @return array{0:int,1:int} [min, max] minutes (ported from the original calculateDeliveryDuration()) */
    public static function estimateEta(int $totalQuantity): array
    {
        return match (true) {
            $totalQuantity <= 5 => [30, 45],
            $totalQuantity <= 15 => [45, 60],
            default => [60, 90],
        };
    }

    private function findByKey(User $user, string $key): ?Order
    {
        return Order::with(['items', 'restaurant'])
            ->where('user_id', $user->id)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function create(User $user, array $data, string $idempotencyKey): Order
    {
        $cart = Cart::where('user_id', $user->id)->lockForUpdate()->first();
        $cartItems = $cart ? $cart->items()->get() : collect();

        if ($cartItems->isEmpty()) {
            throw ApiException::unprocessable('CART_EMPTY', 'Your cart is empty.');
        }

        $restaurant = Restaurant::find($cart->restaurant_id);
        if (! $restaurant || ! $restaurant->is_open || $restaurant->approval_status !== 'approved') {
            throw ApiException::conflict('RESTAURANT_CLOSED', 'This restaurant is not accepting orders right now.');
        }

        $address = Address::where('user_id', $user->id)->find($data['address_id']);
        if (! $address) {
            throw ApiException::notFound('ADDRESS_NOT_FOUND', 'Delivery address not found.');
        }

        $menu = MenuItem::whereIn('id', $cartItems->pluck('menu_item_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $subtotal = 0;
        $totalQty = 0;
        $lines = [];

        foreach ($cartItems as $cartItem) {
            /** @var MenuItem|null $menuItem */
            $menuItem = $menu->get($cartItem->menu_item_id);

            if (! $menuItem || $menuItem->restaurant_id !== $restaurant->id || ! $menuItem->canFulfil($cartItem->quantity)) {
                throw ApiException::conflict(
                    'ITEM_UNAVAILABLE',
                    ($menuItem->name ?? 'An item').' is unavailable or out of stock.',
                    ['menu_item_id' => $cartItem->menu_item_id],
                );
            }

            $lineTotal = $menuItem->price_paise * $cartItem->quantity;
            $subtotal += $lineTotal;
            $totalQty += $cartItem->quantity;
            $lines[] = [$menuItem, $cartItem->quantity, $lineTotal];
        }

        $quote = $this->pricing->quote($subtotal, $data['coupon_code'] ?? null, lockCoupon: true);
        [$etaMin, $etaMax] = self::estimateEta($totalQty);

        $method = PaymentMethod::from($data['payment_method']);
        $status = $method === PaymentMethod::Online ? OrderStatus::PendingPayment : OrderStatus::Placed;

        $order = Order::create([
            'reference' => Order::newReference(),
            'user_id' => $user->id,
            'restaurant_id' => $restaurant->id,
            'coupon_id' => $quote->couponId,
            'coupon_code' => $quote->couponCode,
            'idempotency_key' => $idempotencyKey,
            'status' => $status,
            'payment_method' => $method,
            'payment_status' => PaymentStatus::Pending,
            'delivery_line1' => $address->line1,
            'delivery_line2' => $address->line2,
            'delivery_city' => $address->city,
            'delivery_pincode' => $address->pincode,
            'delivery_phone' => $address->phone,
            'delivery_latitude' => $address->latitude,
            'delivery_longitude' => $address->longitude,
            'subtotal_paise' => $quote->subtotal,
            'discount_paise' => $quote->discount,
            'tax_paise' => $quote->tax,
            'delivery_fee_paise' => $quote->deliveryFee,
            'total_paise' => $quote->total,
            'eco_packaging' => (bool) ($data['eco_packaging'] ?? false),
            'eta_min_minutes' => $etaMin,
            'eta_max_minutes' => $etaMax,
            'placed_at' => $status === OrderStatus::Placed ? now() : null,
        ]);

        foreach ($lines as [$menuItem, $qty, $lineTotal]) {
            $order->items()->create([
                'menu_item_id' => $menuItem->id,
                'name' => $menuItem->name,
                'unit_price_paise' => $menuItem->price_paise,
                'quantity' => $qty,
                'line_total_paise' => $lineTotal,
            ]);

            if ($menuItem->stock !== null) {
                MenuItem::whereKey($menuItem->id)->decrement('stock', $qty);
            }
        }

        if ($quote->couponId !== null) {
            Coupon::whereKey($quote->couponId)->increment('used_count');
        }

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => $status->value,
            'changed_by' => $user->id,
            'note' => 'Order created',
        ]);

        $cart->items()->delete();
        $cart->update(['restaurant_id' => null]);

        // Same transaction as the order: committed together or not at all, delivered at-least-once afterwards.
        $this->outbox->record(Outbox::ORDER_PLACED, ['order_id' => $order->id]);

        return $order->load(['items', 'restaurant']);
    }
}
