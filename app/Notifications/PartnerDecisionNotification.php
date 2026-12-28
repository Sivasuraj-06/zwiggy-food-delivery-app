<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PartnerDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly bool $approved, public readonly string $name, public readonly string $kind) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) config('app.url'), '/').'/#/';
        $page = $this->kind === 'restaurant' ? 'restaurant/login' : 'delivery/login';

        if ($this->approved) {
            return (new MailMessage)
                ->subject('You\'re approved on Zwiggy')
                ->greeting('Welcome aboard')
                ->line("Hi {$notifiable->name}, your application ({$this->name}) was approved. You can log in now.")
                ->action('Log in', $base.$page)
                ->salutation('The Zwiggy team');
        }

        return (new MailMessage)
            ->subject('About your Zwiggy application')
            ->greeting('We couldn\'t approve your application')
            ->line("Hi {$notifiable->name}, we weren't able to approve your application ({$this->name}) this time. Reply to this email if you think we got it wrong.")
            ->salutation('The Zwiggy team');
    }
}
