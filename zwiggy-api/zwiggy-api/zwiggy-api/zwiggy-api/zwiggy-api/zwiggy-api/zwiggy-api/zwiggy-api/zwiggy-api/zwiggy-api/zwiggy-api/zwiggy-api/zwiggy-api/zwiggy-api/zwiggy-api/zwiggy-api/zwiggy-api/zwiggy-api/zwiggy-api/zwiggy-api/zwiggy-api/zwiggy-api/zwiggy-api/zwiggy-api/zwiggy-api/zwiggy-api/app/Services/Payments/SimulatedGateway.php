<?php

namespace App\Services\Payments;

use Illuminate\Support\Str;

/**
 * Offline gateway that behaves like Razorpay (same HMAC-SHA256 signing scheme)
 * so the whole payment flow can be exercised without credentials or network.
 */
class SimulatedGateway implements PaymentGateway
{
    public function __construct(private readonly string $secret) {}

    public function name(): string
    {
        return 'simulated';
    }

    public function createOrder(string $receipt, int $amountPaise): string
    {
        return 'sim_order_'.Str::lower(Str::random(14));
    }

    public function publicConfig(): array
    {
        return ['provider' => 'simulated'];
    }

    public function verifyCheckoutSignature(string $providerOrderId, string $providerPaymentId, string $signature): bool
    {
        return hash_equals($this->sign($providerOrderId.'|'.$providerPaymentId), $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        return hash_equals($this->sign($rawBody), $signature);
    }

    public function refund(string $providerPaymentId, int $amountPaise): string
    {
        return 'sim_rfnd_'.Str::lower(Str::random(12));
    }

    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret);
    }
}
