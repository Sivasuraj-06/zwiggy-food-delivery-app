<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class RazorpayGateway implements PaymentGateway
{
    private const BASE = 'https://api.razorpay.com/v1';

    public function __construct(
        private readonly string $keyId,
        private readonly string $keySecret,
        private readonly string $webhookSecret,
    ) {}

    public function name(): string
    {
        return 'razorpay';
    }

    public function createOrder(string $receipt, int $amountPaise): string
    {
        try {
            return (string) Http::withBasicAuth($this->keyId, $this->keySecret)
                ->timeout(10)->retry(2, 200)
                ->post(self::BASE.'/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => $receipt,
                ])->throw()->json('id');
        } catch (RequestException $e) {
            throw new ApiException(502, 'GATEWAY_ERROR', 'Payment provider is unavailable. Please retry.', [], $e);
        }
    }

    public function publicConfig(): array
    {
        return ['provider' => 'razorpay', 'key_id' => $this->keyId];
    }

    public function verifyCheckoutSignature(string $providerOrderId, string $providerPaymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $providerOrderId.'|'.$providerPaymentId, $this->keySecret), $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '') {
            return false;   // never accept unsigned webhooks because of missing configuration
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $this->webhookSecret), $signature);
    }

    public function refund(string $providerPaymentId, int $amountPaise): string
    {
        // Throws on failure on purpose: the queued RefundOrderPayment job retries with backoff.
        return (string) Http::withBasicAuth($this->keyId, $this->keySecret)
            ->timeout(10)
            ->post(self::BASE."/payments/{$providerPaymentId}/refund", ['amount' => $amountPaise])
            ->throw()->json('id');
    }
}
