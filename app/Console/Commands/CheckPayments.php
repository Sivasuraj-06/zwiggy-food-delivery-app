<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentGateway;
use Illuminate\Console\Command;
use Throwable;

/**
 * Proves the payment configuration works by talking to the provider: with Razorpay it creates a real
 * 1 rupee order using your keys (an order is only a record; nobody is charged).
 */
class CheckPayments extends Command
{
    protected $signature = 'payments:check';

    protected $description = 'Verify the configured payment gateway by creating a test order with the provider.';

    public function handle(PaymentGateway $gateway): int
    {
        $this->line('Driver: '.$gateway->name());

        if ($gateway->name() !== 'razorpay') {
            $this->warn('The simulated gateway is active. Set PAYMENT_DRIVER=razorpay with your Razorpay keys in .env to take real payments.');

            return self::SUCCESS;
        }

        try {
            $id = $gateway->createOrder('zwiggy-check-'.now()->timestamp, 100);
        } catch (Throwable $e) {
            $this->error('Razorpay rejected the request: '.($e->getPrevious()?->getMessage() ?? $e->getMessage()));
            $this->line('Check RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET (both from the same mode, test or live), then run `php artisan config:clear`.');

            return self::FAILURE;
        }

        $keyId = (string) $gateway->publicConfig()['key_id'];
        $this->info("Razorpay accepted your keys ({$keyId}). Created order {$id}.");
        $this->line(str_starts_with($keyId, 'rzp_test_') ? 'Mode: TEST (no real money moves).' : 'Mode: LIVE (real money moves).');

        $secret = (string) config('zwiggy.payments.razorpay.webhook_secret');
        $this->line($secret === ''
            ? 'RAZORPAY_WEBHOOK_SECRET is empty: webhooks will be rejected. Browser confirmation and the reconciler still work.'
            : 'Webhook secret is set. Point Razorpay at '.rtrim((string) config('app.url'), '/').'/api/v1/webhooks/payments');

        return self::SUCCESS;
    }
}
