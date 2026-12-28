<?php

namespace App\Services;

use App\Support\Quote;

/**
 * The only place prices are computed. Clients never send amounts; they send intent
 * (items + quantities + coupon code) and the server derives every figure from the database.
 */
class PricingService
{
    public function __construct(private readonly CouponService $coupons) {}

    public function quote(int $subtotal, ?string $couponCode = null, bool $lockCoupon = false): Quote
    {
        $discount = 0;
        $couponId = null;
        $appliedCode = null;

        if ($couponCode !== null && trim($couponCode) !== '') {
            [$coupon, $discount] = $this->coupons->resolve($couponCode, $subtotal, $lockCoupon);
            $couponId = $coupon->id;
            $appliedCode = $coupon->code;
        }

        $taxable = $subtotal - $discount;
        $tax = (int) round($taxable * config('zwiggy.tax_percent') / 100);
        $deliveryFee = $subtotal >= config('zwiggy.free_delivery_above_paise') ? 0 : config('zwiggy.delivery_fee_paise');

        return new Quote(
            subtotal: $subtotal,
            discount: $discount,
            tax: $tax,
            deliveryFee: $deliveryFee,
            total: $taxable + $tax + $deliveryFee,
            couponId: $couponId,
            couponCode: $appliedCode,
        );
    }
}
