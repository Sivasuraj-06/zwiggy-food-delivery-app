<?php

namespace Tests\Unit;

use App\Services\Payments\SimulatedGateway;
use PHPUnit\Framework\TestCase;

class SimulatedGatewayTest extends TestCase
{
    public function test_webhook_signature_round_trip(): void
    {
        $gw = new SimulatedGateway('s3cret');
        $body = '{"event":"payment.captured"}';

        $this->assertTrue($gw->verifyWebhookSignature($body, $gw->sign($body)));
        $this->assertFalse($gw->verifyWebhookSignature($body.' ', $gw->sign($body)), 'any change to the body must invalidate the signature');
        $this->assertFalse((new SimulatedGateway('other'))->verifyWebhookSignature($body, $gw->sign($body)));
    }

    public function test_checkout_signature_binds_order_and_payment_ids(): void
    {
        $gw = new SimulatedGateway('s3cret');
        $sig = $gw->sign('order_1|pay_1');

        $this->assertTrue($gw->verifyCheckoutSignature('order_1', 'pay_1', $sig));
        $this->assertFalse($gw->verifyCheckoutSignature('order_1', 'pay_2', $sig));
    }
}
