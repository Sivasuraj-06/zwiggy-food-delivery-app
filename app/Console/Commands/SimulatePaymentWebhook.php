<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SimulatePaymentWebhook extends Command
{
    protected $signature = 'payments:simulate-webhook {reference : Order reference, e.g. ZW-AB12CD34} {--lost : Capture the money at the provider but do NOT deliver the webhook (then run payments:reconcile)}';

    protected $description = 'Dev helper: send a signed payment.captured webhook for an order (PAYMENT_DRIVER=simulated).';

    public function handle(PaymentService $payments): int
    {
        if (config('zwiggy.payments.driver') !== 'simulated') {
            $this->error('Only available with PAYMENT_DRIVER=simulated.');

            return self::FAILURE;
        }

        $order = Order::where('reference', $this->argument('reference'))->first();
        $payment = $order ? Payment::where('order_id', $order->id)->where('status', PaymentStatus::Pending->value)->latest('id')->first() : null;

        if (! $payment) {
            $this->error('No pending payment found. Call POST /api/v1/orders/{id}/payment first.');

            return self::FAILURE;
        }

        $paymentId = 'sim_pay_'.Str::lower(Str::random(12));

        if ($this->option('lost')) {
            $gateway = app(PaymentGateway::class);
            if ($gateway instanceof SimulatedGateway) {
                $gateway->recordCapture($payment->provider_order_id, $paymentId, $payment->amount_paise);
            }
            $this->warn('Money captured at the provider, webhook "lost". The order is still '.$order->status->value.'. Run: php artisan payments:reconcile');

            return self::SUCCESS;
        }

        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => $paymentId,
                'order_id' => $payment->provider_order_id,
                'amount' => $payment->amount_paise,
                'status' => 'captured',
            ]]],
        ]);

        $signature = hash_hmac('sha256', $body, (string) config('zwiggy.payments.simulated_secret'));
        $result = $payments->handleWebhook($body, $signature, 'evt_'.Str::lower(Str::random(12)));

        $this->info("Webhook {$result}. Order is now ".$order->fresh()->status->value);

        return self::SUCCESS;
    }
}
