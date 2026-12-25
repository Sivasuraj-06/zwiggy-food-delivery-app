<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Outbox\Outbox;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Webhooks are best-effort: providers retry for a while and then give up, and our server can be down when they
 * arrive. Reconciliation asks the provider directly, so a payment is never stuck "pending" for money we took.
 *
 * Every repair goes through PaymentService::markPaid(), the same idempotent path a webhook uses, so running this
 * twice, or racing a late webhook, is safe.
 */
class PaymentReconciler
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentService $payments,
        private readonly Outbox $outbox,
    ) {}

    /** @return array{checked:int, recovered:int, failed:int, unreachable:int, refunds_requeued:int} */
    public function run(): array
    {
        $stats = ['checked' => 0, 'recovered' => 0, 'failed' => 0, 'unreachable' => 0, 'refunds_requeued' => 0];

        $this->checkPendingPayments($stats);
        $this->requeueStuckRefunds($stats);

        return $stats;
    }

    private function checkPendingPayments(array &$stats): void
    {
        Payment::where('status', PaymentStatus::Pending->value)
            ->where('provider', $this->gateway->name())
            ->where('created_at', '<', now()->subMinutes((int) config('zwiggy.reconcile.grace_minutes')))
            ->where('created_at', '>', now()->subHours((int) config('zwiggy.reconcile.lookback_hours')))
            ->orderBy('id')
            ->chunkById(50, function ($payments) use (&$stats) {
                foreach ($payments as $payment) {
                    $stats['checked']++;

                    try {
                        $remote = $this->gateway->fetchPayment($payment->provider_order_id);
                    } catch (Throwable $e) {
                        $stats['unreachable']++;
                        Log::warning('payments.reconcile_unreachable', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);

                        continue;   // try again on the next run; never guess
                    }

                    if ($remote === null || $remote['status'] === 'pending') {
                        continue;   // customer has not paid (yet)
                    }

                    if ($remote['status'] === 'failed') {
                        $payment->update(['status' => PaymentStatus::Failed, 'failure_reason' => 'Reported failed by provider (reconciliation)']);
                        $stats['failed']++;

                        continue;
                    }

                    $result = $this->payments->reconcileCaptured($payment, $remote['id'], $remote['amount']);

                    if (in_array($result->status, [PaymentStatus::Paid, PaymentStatus::RefundPending, PaymentStatus::Refunded], true)) {
                        $stats['recovered']++;
                        Log::info('payments.reconciled', ['payment_id' => $payment->id, 'result' => $result->status->value]);
                    }
                }
            });
    }

    /** A refund that was requested but never completed (provider outage, worker down): ask for it again. */
    private function requeueStuckRefunds(array &$stats): void
    {
        Payment::where('status', PaymentStatus::RefundPending->value)
            ->whereNull('refund_id')
            ->where('updated_at', '<', now()->subMinutes((int) config('zwiggy.reconcile.stuck_refund_minutes')))
            ->orderBy('id')
            ->chunkById(50, function ($payments) use (&$stats) {
                foreach ($payments as $payment) {
                    $payment->touch();   // so it is re-requested at most once per interval, not on every run
                    $this->outbox->record(Outbox::REFUND_REQUESTED, ['order_id' => $payment->order_id]);
                    $stats['refunds_requeued']++;
                }
            });
    }
}
