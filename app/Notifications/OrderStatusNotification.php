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
        public readonly int $totalPaise = 0,
        public readonly ?int $orderId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** @return array{subject:string, heading:string, body:string} */
    private function copy(): array
    {
        return match ($this->status) {
            'PLACED' => ['subject' => 'Order confirmed', 'heading' => 'We\'ve got your order', 'body' => "Your order from {$this->restaurantName} is confirmed. The restaurant will accept it shortly."],
            'ACCEPTED' => ['subject' => 'Accepted by the restaurant', 'heading' => 'The restaurant accepted your order', 'body' => "{$this->restaurantName} has accepted your order and will start cooking."],
            'PREPARING' => ['subject' => 'Being prepared', 'heading' => 'Your food is being prepared', 'body' => "{$this->restaurantName} is cooking your order. A courier will pick it up when it's ready."],
            'OUT_FOR_DELIVERY' => ['subject' => 'On its way', 'heading' => 'Your order is on the way', 'body' => 'A courier has picked up your order and is heading to you.'],
            'DELIVERED' => ['subject' => 'Delivered', 'heading' => 'Delivered. Enjoy your meal!', 'body' => "Your order from {$this->restaurantName} has been delivered. Tell us how it was from the order page."],
            'CANCELLED' => ['subject' => 'Cancelled', 'heading' => 'Your order was cancelled', 'body' => 'If you paid online, the refund goes back to your original payment method. Banks usually take 5 to 7 working days.'],
            default => ['subject' => ucwords(strtolower(str_replace('_', ' ', $this->status))), 'heading' => 'Order update', 'body' => "Your order from {$this->restaurantName} was updated."],
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $copy = $this->copy();

        $mail = (new MailMessage)
            ->subject("{$copy['subject']}: order {$this->reference}")
            ->greeting($copy['heading'])
            ->line("Hi {$notifiable->name}, {$copy['body']}")
            ->line('**Order** '.$this->reference.'  \\'."\n".'**Restaurant** '.$this->restaurantName
                .($this->totalPaise > 0 ? '  \\'."\n".'**Total** ₹'.number_format($this->totalPaise / 100, 2) : ''));

        if ($this->orderId !== null && $this->status !== 'CANCELLED') {
            $mail->action($this->status === 'DELIVERED' ? 'View your order' : 'Track your order', rtrim((string) config('app.url'), '/').'/#/orders/'.$this->orderId);
        }

        return $mail->salutation('The Zwiggy team');
    }
}
