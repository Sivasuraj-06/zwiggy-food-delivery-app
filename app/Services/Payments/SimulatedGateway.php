<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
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

    /**
     * Test/demo hook: the "provider" captured money for this order. State lives in the cache so it is visible
     * across processes (artisan command vs web server) with a shared cache store such as file or redis.
     */
    public function recordCapture(string $providerOrderId, string $providerPaymentId, int $amountPaise): void
    {
        Cache::put("sim_gateway:capture:{$providerOrderId}", [
            'status' => 'captured', 'id' => $providerPaymentId, 'amount' => $amountPaise,
        ], now()->addDays(2));
    }

    public function fetchPayment(string $providerOrderId): ?array
    {
        return Cache::get("sim_gateway:capture:{$providerOrderId}");
    }

    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret);
    }
}
