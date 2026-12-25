<?php

namespace App\Jobs;

use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refunds talk to an external API, so they run asynchronously with exponential-ish backoff.
 * After the final attempt the job lands in `failed_jobs` (our dead-letter store) and is logged for ops.
 * `php artisan queue:retry all` replays them; PaymentService::refund() is idempotent so replays are safe.
 */
class RefundOrderPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly int $orderId) {}

    public function handle(PaymentService $payments): void
    {
        $payments->refund($this->orderId);
    }

    public function failed(Throwable $e): void
    {
        Log::critical('payments.refund_failed_permanently', ['order_id' => $this->orderId, 'error' => $e->getMessage()]);
    }
}
