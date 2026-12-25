<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Services\OrderStateMachine;
use Illuminate\Console\Command;

class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Cancel online orders that were not paid within the payment window (restores stock and coupons).';

    public function handle(OrderStateMachine $machine): int
    {
        $cutoff = now()->subMinutes((int) config('zwiggy.unpaid_order_ttl_minutes'));
        $expired = 0;

        Order::where('status', OrderStatus::PendingPayment->value)
            ->where('payment_method', PaymentMethod::Online->value)
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($machine, &$expired) {
                foreach ($orders as $order) {
                    try {
                        $machine->transition($order, OrderStatus::Cancelled, null, 'Payment window expired');
                        $expired++;
                    } catch (ApiException) {
                        // The order moved (e.g. paid a moment ago) between the query and the lock: leave it.
                    }
                }
            });

        $this->info("Expired {$expired} unpaid order(s).");

        return self::SUCCESS;
    }
}
