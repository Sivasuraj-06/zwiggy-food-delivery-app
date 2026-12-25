<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Notifications\OrderStatusNotification;

class SendOrderPlacedNotification
{
    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;

        $order->user->notify(new OrderStatusNotification(
            $order->reference,
            $order->status->value,
            $order->restaurant->name,
            $order->total_paise,
            $order->id,
        ));
    }
}
