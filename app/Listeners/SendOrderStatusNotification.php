<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\GenerateInvoice;
use App\Notifications\OrderStatusNotification;

class SendOrderStatusNotification
{
    public function handle(OrderStatusChanged $event): void
    {
        $order = $event->order->loadMissing(['user', 'restaurant']);

        $order->user->notify(new OrderStatusNotification(
            $order->reference,
            $order->status->value,
            $order->restaurant->name,
            $order->total_paise,
            $order->id,
        ));

        if ($order->status === OrderStatus::Delivered) {
            GenerateInvoice::dispatch($order->id);
        }
    }
}
