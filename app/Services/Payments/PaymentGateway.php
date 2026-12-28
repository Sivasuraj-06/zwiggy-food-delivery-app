<?php

namespace App\Services\Payments;

/** Provider abstraction: swap Razorpay for Stripe/PayU by adding one class and one config value. */
interface PaymentGateway
{
    public function name(): string;

    /** Create the provider-side order; returns the provider's order id. */
    public function createOrder(string $receipt, int $amountPaise): string;

    /** Public values the frontend checkout widget needs (never secrets). */
    public function publicConfig(): array;

    public function verifyCheckoutSignature(string $providerOrderId, string $providerPaymentId, string $signature): bool;

    public function verifyWebhookSignature(string $rawBody, string $signature): bool;

    /** Refund a captured payment; returns the provider's refund id. */
    public function refund(string $providerPaymentId, int $amountPaise): string;

    /**
     * Ask the provider what actually happened to an order (used by reconciliation when a webhook never arrived).
     * Returns null when the customer never attempted to pay.
     *
     * @return array{status: 'captured'|'failed'|'pending', id: string, amount: int}|null
     */
    public function fetchPayment(string $providerOrderId): ?array;
}
