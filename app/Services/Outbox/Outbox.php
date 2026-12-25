<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Records a side effect ("tell the customer", "refund this payment") as a row in the caller's transaction.
 *
 * If the transaction rolls back, the row vanishes with it, so no phantom events. If it commits, the row is
 * guaranteed to exist and will be delivered, even if the process dies a microsecond later.
 */
class Outbox
{
    public const ORDER_PLACED = 'order.placed';

    public const ORDER_STATUS_CHANGED = 'order.status_changed';

    public const REFUND_REQUESTED = 'payment.refund_requested';

    public function record(string $type, array $payload): OutboxEvent
    {
        $event = OutboxEvent::create([
            'type' => $type,
            'payload' => $payload,
            'available_at' => now(),
        ]);

        // Fast path: deliver as soon as the OUTERMOST transaction commits (runs immediately when there is none).
        // Failure here is harmless: the row stays in the table and the scheduled `outbox:publish` sweep delivers it.
        DB::afterCommit(function () {
            try {
                app(OutboxPublisher::class)->publish(25);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $event;
    }
}
