<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Coupon;

class CouponService
{
    /**
     * Validate a coupon against a subtotal and compute the discount.
     * With $lock = true the row is locked so concurrent checkouts cannot exceed usage_limit.
     *
     * @return array{0: Coupon, 1: int} [coupon, discountPaise]
     */
    public function resolve(string $code, int $subtotal, bool $lock = false): array
    {
        $query = Coupon::where('code', strtoupper(trim($code)));
        if ($lock) {
            $query->lockForUpdate();
        }

        /** @var Coupon|null $coupon */
        $coupon = $query->first();

        if (! $coupon || ! $coupon->is_active) {
            throw ApiException::unprocessable('COUPON_INVALID', 'This coupon is not valid.');
        }
        if (($coupon->starts_at && $coupon->starts_at->isFuture()) || ($coupon->expires_at && $coupon->expires_at->isPast())) {
            throw ApiException::unprocessable('COUPON_EXPIRED', 'This coupon is not active right now.');
        }
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ApiException::unprocessable('COUPON_EXHAUSTED', 'This coupon has reached its usage limit.');
        }
        if ($subtotal < $coupon->min_order_paise) {
            throw ApiException::unprocessable('COUPON_MIN_ORDER', 'Order value is below the coupon minimum.', [
                'min_order_paise' => $coupon->min_order_paise,
            ]);
        }

        $discount = $coupon->type === 'percent'
            ? intdiv($subtotal * $coupon->value, 100)
            : $coupon->value;

        if ($coupon->max_discount_paise !== null) {
            $discount = min($discount, $coupon->max_discount_paise);
        }

        return [$coupon, min($discount, $subtotal)];
    }
}
