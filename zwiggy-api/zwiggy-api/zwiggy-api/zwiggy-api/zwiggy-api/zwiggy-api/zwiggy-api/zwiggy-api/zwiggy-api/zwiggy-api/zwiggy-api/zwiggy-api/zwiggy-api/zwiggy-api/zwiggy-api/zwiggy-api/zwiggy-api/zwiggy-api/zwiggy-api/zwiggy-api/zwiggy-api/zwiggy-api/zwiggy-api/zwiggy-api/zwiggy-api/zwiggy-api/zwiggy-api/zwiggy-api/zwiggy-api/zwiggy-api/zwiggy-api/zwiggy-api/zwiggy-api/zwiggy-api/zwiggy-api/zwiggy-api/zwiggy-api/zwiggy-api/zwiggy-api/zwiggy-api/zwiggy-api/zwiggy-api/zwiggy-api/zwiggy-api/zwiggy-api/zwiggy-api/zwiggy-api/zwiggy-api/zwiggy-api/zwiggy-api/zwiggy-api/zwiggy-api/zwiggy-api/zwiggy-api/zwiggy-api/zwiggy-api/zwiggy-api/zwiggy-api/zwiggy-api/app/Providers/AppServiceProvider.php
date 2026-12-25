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
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('orders', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));

        ResetPassword::createUrlUsing(function ($user, string $token) {
            return rtrim(config('zwiggy.frontend_url'), '/').'/reset-password?token='.$token
                .'&email='.urlencode($user->getEmailForPasswordReset());
        });
    }
}
