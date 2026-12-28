<?php

namespace App\Services\Outbox;

use App\Enums\OrderStatus;
use App\Events\OrderPlaced;
use App\Events\OrderStatusChanged;
use App\Jobs\RefundOrderPayment;
use App\Models\Order;
use App\Models\OutboxEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

/**
 * Delivers outbox rows at-least-once.
 *
 * Concurrency: a row is claimed with one atomic conditional UPDATE (a lease), so two publishers (the request that
 * just committed, the scheduler, several workers) never process the same row together, and no long transaction or
 * SKIP LOCKED support is needed. A publisher that dies mid-row simply lets the lease expire; the row is retried.
 * Consequence: handlers must be idempotent or tolerate a rare duplicate (refunds are idempotent; a duplicate
 * notification is acceptable).
 */
class OutboxPublisher
{
    /** @return array{published:int, retrying:int, parked:int} */
    public function publish(int $limit = 100): array
    {
        $stats = ['published' => 0, 'retrying' => 0, 'parked' => 0];

        $ids = OutboxEvent::due()->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            if (! $this->claim($id)) {
                continue;   // another publisher got it first
            }

            $event = OutboxEvent::find($id);
            if (! $event) {
                continue;
            }

            try {
                $this->handle($event);
                $event->update(['processed_at' => now(), 'locked_until' => null, 'last_error' => null]);
                $stats['published']++;
            } catch (Throwable $e) {
                $stats[$this->fail($event, $e)]++;
            }
        }

        return $stats;
    }

    /** @return array{pending:int, parked:int, oldest_pending_age_seconds:int} */
    public function backlog(): array
    {
        $oldest = OutboxEvent::undelivered()->min('created_at');

        return [
            'pending' => OutboxEvent::undelivered()->count(),
            'parked' => OutboxEvent::whereNotNull('failed_at')->whereNull('processed_at')->count(),
            'oldest_pending_age_seconds' => $oldest ? max(0, (int) Carbon::parse($oldest)->diffInSeconds(now())) : 0,
        ];
    }

    private function claim(int $id): bool
    {
        return OutboxEvent::whereKey($id)
            ->undelivered()
            ->where('available_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', now()))
            ->update(['locked_until' => now()->addSeconds((int) config('zwiggy.outbox.lease_seconds'))]) === 1;
    }

    /** @return 'retrying'|'parked' */
    private function fail(OutboxEvent $event, Throwable $e): string
    {
        $attempts = $event->attempts + 1;
        $parked = $attempts >= (int) config('zwiggy.outbox.max_attempts');

        $event->update([
            'attempts' => $attempts,
            'locked_until' => null,
            'last_error' => substr($e::class.': '.$e->getMessage(), 0, 1000),
            'available_at' => now()->addSeconds(min(5 * (2 ** ($attempts - 1)), 3600)),   // 5s, 10s, 20s ... capped at 1h
            'failed_at' => $parked ? now() : null,
        ]);

        Log::error($parked ? 'outbox.parked' : 'outbox.retry', [
            'outbox_id' => $event->id, 'type' => $event->type, 'attempts' => $attempts, 'error' => $e->getMessage(),
        ]);

        return $parked ? 'parked' : 'retrying';
    }

    private function handle(OutboxEvent $event): void
    {
        $payload = $event->payload;

        match ($event->type) {
            Outbox::ORDER_PLACED => $this->orderPlaced($payload),
            Outbox::ORDER_STATUS_CHANGED => $this->orderStatusChanged($payload),
            Outbox::REFUND_REQUESTED => RefundOrderPayment::dispatch((int) $payload['order_id']),
            default => throw new UnexpectedValueException("Unknown outbox event type [{$event->type}]"),
        };
    }

    private function orderPlaced(array $payload): void
    {
        $order = Order::with(['user', 'restaurant'])->find($payload['order_id']);

        if ($order) {
            event(new OrderPlaced($order));
        }
    }

    private function orderStatusChanged(array $payload): void
    {
        $order = Order::with(['user', 'restaurant'])->find($payload['order_id']);

        if ($order) {
            // The order may have moved on again before this row was delivered. Report the status this event is
            // about (in memory only, never saved) so each notification is accurate.
            $order->setAttribute('status', OrderStatus::from($payload['to']));

            event(new OrderStatusChanged($order, OrderStatus::from($payload['from'])));
        }
    }
}
