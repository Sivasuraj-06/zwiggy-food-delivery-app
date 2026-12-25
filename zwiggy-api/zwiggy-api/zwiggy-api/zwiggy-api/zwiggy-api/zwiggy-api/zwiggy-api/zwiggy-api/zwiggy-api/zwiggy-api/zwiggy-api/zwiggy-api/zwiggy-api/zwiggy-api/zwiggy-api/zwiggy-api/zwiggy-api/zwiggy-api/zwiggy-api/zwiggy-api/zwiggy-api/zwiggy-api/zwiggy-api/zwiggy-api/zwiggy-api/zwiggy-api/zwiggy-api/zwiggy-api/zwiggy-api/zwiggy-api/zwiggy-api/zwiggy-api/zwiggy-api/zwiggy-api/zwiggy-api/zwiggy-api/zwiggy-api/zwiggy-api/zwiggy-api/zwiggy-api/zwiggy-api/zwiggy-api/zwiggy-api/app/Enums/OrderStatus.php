<?php

namespace App\Enums;

/**
 * Order lifecycle. The allowed edges live here, in one place, so the
 * state machine service and the tests share a single source of truth.
 *
 *   PENDING_PAYMENT -> PLACED -> ACCEPTED -> PREPARING -> OUT_FOR_DELIVERY -> DELIVERED
 *   (any non-terminal state before OUT_FOR_DELIVERY) -> CANCELLED
 */
enum OrderStatus: string
{
    case PendingPayment = 'PENDING_PAYMENT';
    case Placed = 'PLACED';
    case Accepted = 'ACCEPTED';
    case Preparing = 'PREPARING';
    case OutForDelivery = 'OUT_FOR_DELIVERY';
    case Delivered = 'DELIVERED';
    case Cancelled = 'CANCELLED';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Placed, self::Cancelled],
            self::Placed => [self::Accepted, self::Cancelled],
            self::Accepted => [self::Preparing, self::Cancelled],
            self::Preparing => [self::OutForDelivery, self::Cancelled],
            self::OutForDelivery => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function isTerminal(): bool
    {
        return $this->next() === [];
    }

    public function isCustomerCancellable(): bool
    {
        return in_array($this, [self::PendingPayment, self::Placed], true);
    }
}
