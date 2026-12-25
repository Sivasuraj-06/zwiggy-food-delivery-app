<?php

namespace App\Support;

/** Immutable price breakdown (all amounts in paise). */
final class Quote
{
    public function __construct(
        public readonly int $subtotal,
        public readonly int $discount,
        public readonly int $tax,
        public readonly int $deliveryFee,
        public readonly int $total,
        public readonly ?int $couponId = null,
        public readonly ?string $couponCode = null,
    ) {}

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'currency' => config('zwiggy.currency'),
            'subtotal_paise' => $this->subtotal,
            'discount_paise' => $this->discount,
            'tax_paise' => $this->tax,
            'delivery_fee_paise' => $this->deliveryFee,
            'total_paise' => $this->total,
            'coupon_code' => $this->couponCode,
        ];
    }
}
