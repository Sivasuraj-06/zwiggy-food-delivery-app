<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Queued: sending mail never blocks the HTTP request. Only scalars are carried so the payload stays tiny. */
class OrderStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $reference,
        public readonly string $status,
        public readonly string $restaurantName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $label = ucwords(strtolower(str_replace('_', ' ', $this->status)));

        return (new MailMessage)
            ->subject("Zwiggy order {$this->reference}: {$label}")
            ->greeting("Hi {$notifiable->name},")
            ->line("Your order {$this->reference} from {$this->restaurantName} is now: {$label}.")
            ->line('Thanks for ordering with Zwiggy!');
    }
}
