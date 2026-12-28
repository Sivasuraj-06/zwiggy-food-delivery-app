<?php

namespace Tests\Unit;

use App\Services\CouponService;
use App\Services\PricingService;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    private function pricing(): PricingService
    {
        return new PricingService(new CouponService);
    }

    public function test_small_order_pays_delivery_fee_and_gst(): void
    {
        $q = $this->pricing()->quote(10000);

        $this->assertSame(10000, $q->subtotal);
        $this->assertSame(500, $q->tax);            // 5% GST
        $this->assertSame(3000, $q->deliveryFee);
        $this->assertSame(13500, $q->total);
    }

    public function test_large_order_gets_free_delivery(): void
    {
        $q = $this->pricing()->quote(60000);

        $this->assertSame(0, $q->deliveryFee);
        $this->assertSame(3000, $q->tax);
        $this->assertSame(63000, $q->total);
    }

    public function test_total_is_always_the_sum_of_its_parts(): void
    {
        foreach ([100, 999, 12345, 49999, 50000, 777777] as $subtotal) {
            $q = $this->pricing()->quote($subtotal);
            $this->assertSame($q->subtotal - $q->discount + $q->tax + $q->deliveryFee, $q->total);
        }
    }
}
