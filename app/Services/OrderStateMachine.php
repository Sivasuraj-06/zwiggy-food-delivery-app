<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Every status change in the system goes through transition():
 *  1. lock the order row (no two actors can race a change),
 *  2. validate the edge against OrderStatus::next(),
 *  3. check the actor's role is allowed to make that edge,
 *  4. apply side effects (stock, coupon, payment bookkeeping) and write the audit row,
 *  5. record the domain event (and refund request, if any) in the outbox, inside the same transaction.
 */
class OrderStateMachine
{
    public function __construct(private readonly Outbox $outbox) {}

    public function transition(Order $order, OrderStatus $to, ?User $actor = null, ?string $note = null): Order
    {
        $updated = DB::transaction(function () use ($order, $to, $actor, $note) {
            /** @var Order $locked */
            $locked = Order::with('restaurant')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw ApiException::conflict(
                    'INVALID_TRANSITION',
                    "Order cannot move from {$from->value} to {$to->value}.",
                    ['from' => $from->value, 'to' => $to->value, 'allowed' => array_map(fn (OrderStatus $s) => $s->value, $from->next())],
                );
            }

            $this->authorize($actor, $locked, $from, $to);

            $needsRefund = false;
            $locked->status = $to;

            if ($to === OrderStatus::Placed && $locked->placed_at === null) {
                $locked->placed_at = now();
            }

            if ($to === OrderStatus::OutForDelivery && $actor?->hasRole(Role::Delivery) && $locked->delivery_partner_id === null) {
                $locked->delivery_partner_id = $actor->id;
            }

            if ($to === OrderStatus::Delivered) {
                $locked->delivered_at = now();
                if ($locked->payment_method === PaymentMethod::Cod) {
                    $locked->payment_status = PaymentStatus::Paid;   // cash collected at the door
                }
            }

            if ($to === OrderStatus::Cancelled) {
                $locked->cancelled_at = now();
                $locked->cancel_reason = $note;
                $needsRefund = $this->unwindCancellation($locked);
            }

            $locked->save();

            OrderStatusHistory::create([
                'order_id' => $locked->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'changed_by' => $actor?->id,
                'note' => $note,
            ]);

            $this->outbox->record(Outbox::ORDER_STATUS_CHANGED, ['order_id' => $locked->id, 'from' => $from->value, 'to' => $to->value]);

            if ($needsRefund) {
                $this->outbox->record(Outbox::REFUND_REQUESTED, ['order_id' => $locked->id]);
            }

            return $locked;
        });

        return $updated;
    }

    private function authorize(?User $actor, Order $order, OrderStatus $from, OrderStatus $to): void
    {
        if ($actor === null) {
            return;   // system actor: payment webhooks, expiry job
        }

        $allowed = match ($actor->role) {
            Role::Admin => true,
            Role::Customer => $order->user_id === $actor->id
                && $to === OrderStatus::Cancelled
                && $from->isCustomerCancellable(),
            Role::Owner => $order->restaurant->owner_id === $actor->id
                && in_array($to, [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Cancelled], true),
            Role::Delivery => match ($to) {
                OrderStatus::OutForDelivery => $order->delivery_partner_id === null || $order->delivery_partner_id === $actor->id,
                OrderStatus::Delivered => $order->delivery_partner_id === $actor->id,
                default => false,
            },
        };

        if (! $allowed) {
            throw ApiException::forbidden('TRANSITION_FORBIDDEN', "You cannot move this order to {$to->value}.");
        }
    }

    /** Give stock and coupon usage back; returns true when a captured payment must be refunded. */
    private function unwindCancellation(Order $order): bool
    {
        foreach ($order->items()->whereNotNull('menu_item_id')->get() as $item) {
            MenuItem::withTrashed()->whereKey($item->menu_item_id)->whereNotNull('stock')->increment('stock', $item->quantity);
        }

        if ($order->coupon_id !== null) {
            Coupon::whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
        }

        if ($order->payment_status === PaymentStatus::Paid) {
            $order->payment_status = PaymentStatus::RefundPending;
            Payment::where('order_id', $order->id)
                ->where('status', PaymentStatus::Paid->value)
                ->update(['status' => PaymentStatus::RefundPending->value]);

            return true;
        }

        if ($order->payment_method === PaymentMethod::Online && $order->payment_status === PaymentStatus::Pending) {
            $order->payment_status = PaymentStatus::Failed;
        }

        return false;
    }
}
