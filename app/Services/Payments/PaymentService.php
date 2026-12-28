<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\OrderStateMachine;
use App\Services\Outbox\Outbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $machine,
        private readonly Outbox $outbox,
    ) {}

    public function publicConfig(): array
    {
        return $this->gateway->publicConfig();
    }

    /** Start (or resume) an online payment for an order awaiting payment. */
    public function initiate(Order $order): Payment
    {
        if ($order->payment_method !== PaymentMethod::Online) {
            throw ApiException::conflict('NOT_ONLINE_ORDER', 'This order is cash on delivery.');
        }
        if ($order->status !== OrderStatus::PendingPayment) {
            throw ApiException::conflict('ORDER_NOT_PAYABLE', 'This order is not awaiting payment.');
        }

        $existing = Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Pending->value)
            ->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        $providerOrderId = $this->gateway->createOrder($order->reference, $order->total_paise);

        return Payment::create([
            'order_id' => $order->id,
            'provider' => $this->gateway->name(),
            'provider_order_id' => $providerOrderId,
            'amount_paise' => $order->total_paise,
            'currency' => config('zwiggy.currency'),
            'status' => PaymentStatus::Pending,
        ]);
    }

    /** Browser-side confirmation: the checkout widget returns a signed (order_id, payment_id) pair. */
    public function confirmCheckout(Order $order, string $providerOrderId, string $providerPaymentId, string $signature): Payment
    {
        $payment = Payment::where('order_id', $order->id)->where('provider_order_id', $providerOrderId)->first();
        if (! $payment) {
            throw ApiException::notFound('PAYMENT_NOT_FOUND', 'No such payment for this order.');
        }

        if (! $this->gateway->verifyCheckoutSignature($providerOrderId, $providerPaymentId, $signature)) {
            throw ApiException::badRequest('INVALID_SIGNATURE', 'Payment signature verification failed.');
        }

        return $this->markPaid($payment, $providerPaymentId, $payment->amount_paise);
    }

    /**
     * Server-to-server confirmation. Verified by HMAC, deduplicated by event id,
     * and processed in one transaction so a failure lets the provider's retry succeed.
     *
     * @return 'processed'|'duplicate'
     */
    public function handleWebhook(string $rawBody, ?string $signature, ?string $eventId): string
    {
        if (! $signature || ! $this->gateway->verifyWebhookSignature($rawBody, $signature)) {
            throw new ApiException(401, 'INVALID_SIGNATURE', 'Webhook signature mismatch.');
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ! isset($payload['event'])) {
            throw ApiException::badRequest('INVALID_PAYLOAD', 'Webhook body is not a valid event.');
        }

        $eventId = $eventId ?: hash('sha256', $rawBody);

        try {
            DB::transaction(function () use ($payload, $eventId) {
                $event = WebhookEvent::create([
                    'provider' => $this->gateway->name(),
                    'event_id' => $eventId,
                    'type' => (string) $payload['event'],
                ]);

                $entity = $payload['payload']['payment']['entity'] ?? [];

                match ($payload['event']) {
                    'payment.captured' => $this->onCaptured($entity),
                    'payment.failed' => $this->onFailed($entity),
                    'refund.processed' => $this->onRefundProcessed($payload['payload']['refund']['entity'] ?? []),
                    default => Log::info('payments.webhook_ignored', ['type' => $payload['event']]),
                };

                $event->update(['processed_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        return 'processed';
    }

    /** Called by the queued RefundOrderPayment job (retried with backoff on provider errors). */
    public function refund(int $orderId): void
    {
        $order = Order::find($orderId);
        if (! $order || $order->status !== OrderStatus::Cancelled) {
            return;
        }

        $payment = Payment::where('order_id', $orderId)
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::RefundPending->value])
            ->latest('id')->first();

        if (! $payment || ! $payment->provider_payment_id) {
            return;   // nothing captured, or already refunded: job is idempotent
        }

        // A payment taken through another provider (for example one made while the simulated gateway was active) can
        // never be refunded by this one: asking would fail forever. Close it locally and leave a trace in the log.
        if ($payment->provider !== $this->gateway->name()) {
            Log::warning('payments.refund_foreign_provider', ['order_id' => $orderId, 'payment_provider' => $payment->provider, 'active_gateway' => $this->gateway->name()]);
            $refundId = 'void-'.$payment->provider;
        } else {
            $refundId = $this->gateway->refund($payment->provider_payment_id, $payment->amount_paise);
        }

        DB::transaction(function () use ($payment, $refundId, $orderId) {
            $payment->update(['status' => PaymentStatus::Refunded, 'refund_id' => $refundId]);
            Order::whereKey($orderId)->update(['payment_status' => PaymentStatus::Refunded->value]);
        });
    }

    private function onCaptured(array $entity): void
    {
        $payment = Payment::where('provider_order_id', $entity['order_id'] ?? '')->first();
        if (! $payment) {
            Log::warning('payments.webhook_unknown_order', ['provider_order_id' => $entity['order_id'] ?? null]);

            return;
        }

        $this->markPaid($payment, (string) ($entity['id'] ?? ''), (int) ($entity['amount'] ?? 0));
    }

    private function onFailed(array $entity): void
    {
        $payment = Payment::where('provider_order_id', $entity['order_id'] ?? '')
            ->where('status', PaymentStatus::Pending->value)->first();

        $payment?->update([
            'status' => PaymentStatus::Failed,
            'failure_reason' => substr((string) ($entity['error_description'] ?? 'Payment failed'), 0, 250),
        ]);
    }

    private function onRefundProcessed(array $entity): void
    {
        Payment::where('provider_payment_id', $entity['payment_id'] ?? '')
            ->where('status', '!=', PaymentStatus::Refunded->value)
            ->update(['status' => PaymentStatus::Refunded->value, 'refund_id' => $entity['id'] ?? null]);
    }

    /**
     * Idempotent: a second confirmation (browser verify + webhook both arrive) is a no-op.
     * Edge cases handled: amount tampering/mismatch, and money arriving after the order was cancelled/expired.
     */
    private function markPaid(Payment $payment, string $providerPaymentId, int $amount): Payment
    {
        return DB::transaction(function () use ($payment, $providerPaymentId, $amount) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Paid) {
                return $locked;
            }

            if ($amount !== $locked->amount_paise) {
                $locked->update(['status' => PaymentStatus::Failed, 'failure_reason' => 'AMOUNT_MISMATCH']);
                Log::error('payments.amount_mismatch', ['payment_id' => $locked->id, 'expected' => $locked->amount_paise, 'got' => $amount]);

                return $locked;
            }

            $order = Order::whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            if ($order->status === OrderStatus::PendingPayment) {
                $locked->update(['status' => PaymentStatus::Paid, 'provider_payment_id' => $providerPaymentId]);
                $order->update(['payment_status' => PaymentStatus::Paid]);
                $this->machine->transition($order, OrderStatus::Placed, null, 'Payment captured');
            } else {
                // Customer paid after the order was cancelled/expired: take it, then give it straight back.
                $locked->update(['status' => PaymentStatus::RefundPending, 'provider_payment_id' => $providerPaymentId]);
                $order->update(['payment_status' => PaymentStatus::RefundPending]);
                // Recorded in this transaction, so it commits with it (also when we are nested in a webhook transaction).
                $this->outbox->record(Outbox::REFUND_REQUESTED, ['order_id' => $order->id]);
            }

            return $locked->refresh();
        });
    }

    /**
     * The provider says this payment was captured but we never heard (lost webhook). Same idempotent path as a
     * webhook or browser confirmation, including the amount check and the paid-after-cancel automatic refund.
     */
    public function reconcileCaptured(Payment $payment, string $providerPaymentId, int $amountPaise): Payment
    {
        return $this->markPaid($payment, $providerPaymentId, $amountPaise);
    }
}
