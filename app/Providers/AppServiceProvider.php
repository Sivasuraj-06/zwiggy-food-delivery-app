<?php

namespace App\Providers;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\RazorpayGateway;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, function () {
            $cfg = config('zwiggy.payments');

            if ($cfg['driver'] === 'razorpay' && ($cfg['razorpay']['key_id'] === null || $cfg['razorpay']['key_id'] === '' || (string) $cfg['razorpay']['key_secret'] === '')) {
                throw new \RuntimeException('PAYMENT_DRIVER=razorpay needs RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env. Run `php artisan payments:check` after setting them.');
            }
            if ($cfg['driver'] !== 'razorpay' && app()->isProduction()) {
                throw new \RuntimeException('The simulated payment gateway cannot run in production. Set PAYMENT_DRIVER=razorpay.');
            }

            return match ($cfg['driver']) {
                'razorpay' => new RazorpayGateway(
                    (string) $cfg['razorpay']['key_id'],
                    (string) $cfg['razorpay']['key_secret'],
                    (string) $cfg['razorpay']['webhook_secret'],
                ),
                default => new SimulatedGateway((string) $cfg['simulated_secret']),
            };
        });

        // Structured JSON logs on stderr (set LOG_CHANNEL=json) - friendly to Docker/ELK/CloudWatch.
        config(['logging.channels.json' => [
            'driver' => 'monolog',
            'level' => 'info',
            'handler' => StreamHandler::class,
            'handler_with' => ['stream' => 'php://stderr'],
            'formatter' => JsonFormatter::class,
        ]]);
    }

    public function boot(): void
    {
        \Illuminate\Auth\Notifications\VerifyEmail::createUrlUsing(fn ($user) => \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'verification.browser',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        ));

        $limits = config('zwiggy.rate_limits');

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute($limits['api'])->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute($limits['auth'])->by($r->ip()));
        RateLimiter::for('orders', fn (Request $r) => Limit::perMinute($limits['orders'])->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute($limits['webhooks'])->by($r->ip()));

        \Illuminate\Auth\Notifications\VerifyEmail::toMailUsing(function ($notifiable, string $url) {
            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('Confirm your email to start ordering on Zwiggy')
                ->greeting('Welcome to Zwiggy, '.$notifiable->name)
                ->line('One quick step before your first order: confirm that this is your email address.')
                ->action('Confirm my email', $url)
                ->line('The link works for '.(int) config('auth.verification.expire', 60).' minutes. If it expires, open Zwiggy and ask for a new one.')
                ->line('You didn\'t create a Zwiggy account? You can ignore this email.')
                ->salutation('Hungry already? The Zwiggy team');
        });

        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $url = rtrim((string) config('app.url'), '/').'/#/reset?token='.$token.'&email='.urlencode($notifiable->getEmailForPasswordReset());

            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('Reset your Zwiggy password')
                ->greeting('Hi '.$notifiable->name.',')
                ->line('We received a request to reset the password for your Zwiggy account.')
                ->action('Choose a new password', $url)
                ->line('The link works for '.(int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60).' minutes. Your password stays the same until you use it.')
                ->line('Didn\'t ask for this? Ignore this email. Nobody can change your password without the link.')
                ->salutation('The Zwiggy team');
        });

        config(['mail.markdown.theme' => 'zwiggy']);

        ResetPassword::createUrlUsing(function ($user, string $token) {
            return rtrim((string) config('app.url'), '/').'/#/reset?token='.$token
                .'&email='.urlencode($user->getEmailForPasswordReset());
        });
    }
}
