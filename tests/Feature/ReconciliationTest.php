<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    /** @return array{0: User, 1: int, 2: Payment} */
    private function onlineOrder(int $price = 10000): array
    {
        [, $item] = $this->makeShop($price);
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item, 1, ['payment_method' => 'online'])->assertCreated()->json('data.id');

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/payment")->assertCreated();

        return [$customer, $id, Payment::where('order_id', $id)->firstOrFail()];
    }

    /** The provider captured the money but its webhook never reached us. */
    private function captureAtProvider(Payment $payment, ?int $amount = null, string $paymentId = 'pay_lost_1'): void
    {
        app(PaymentGateway::class)->recordCapture($payment->provider_order_id, $paymentId, $amount ?? $payment->amount_paise);
    }

    public function test_a_lost_webhook_is_recovered_and_the_order_is_placed(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $this->captureAtProvider($payment);

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('recovered 1');

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PLACED', 'payment_status' => 'PAID']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'PAID', 'provider_payment_id' => 'pay_lost_1']);
    }

    public function test_running_it_twice_changes_nothing_the_second_time(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $this->captureAtProvider($payment);
        $this->travel(5)->minutes();

        $this->artisan('payments:reconcile')->assertSuccessful();
        $history = OrderStatusHistory::where('order_id', $id)->count();

        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('Checked 0');

        $this->assertSame($history, OrderStatusHistory::where('order_id', $id)->count());
    }

    public function test_a_late_normal_webhook_after_reconciliation_is_harmless(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $this->captureAtProvider($payment);
        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $history = OrderStatusHistory::where('order_id', $id)->count();

        $this->signedWebhook($this->capturedPayload($payment->provider_order_id, $payment->amount_paise, 'pay_lost_1'), 'evt_late')->assertOk();

        $this->assertSame($history, OrderStatusHistory::where('order_id', $id)->count());
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PLACED', 'payment_status' => 'PAID']);
    }

    public function test_recent_payments_get_the_grace_period_to_receive_their_webhook(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $this->captureAtProvider($payment);

        $this->travel(1)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('Checked 0');

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
    }

    public function test_nothing_is_changed_when_the_customer_never_paid(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('recovered 0');

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'PENDING']);
    }

    public function test_money_found_after_the_order_expired_is_refunded(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        $this->travel(16)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertSame('CANCELLED', Order::find($id)->status->value);

        $this->captureAtProvider($payment);
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'CANCELLED', 'payment_status' => 'REFUNDED']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'REFUNDED']);
    }

    public function test_an_amount_mismatch_is_never_marked_paid(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $this->captureAtProvider($payment, $payment->amount_paise - 1);

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('recovered 0');

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'FAILED', 'failure_reason' => 'AMOUNT_MISMATCH']);
    }

    public function test_an_unreachable_provider_leaves_everything_for_the_next_run(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        $this->app->bind(PaymentGateway::class, fn () => new class('x') extends SimulatedGateway
        {
            public function fetchPayment(string $providerOrderId): ?array
            {
                throw new \RuntimeException('provider down');
            }
        });

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('unreachable 1');

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'PENDING']);
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
    }

    public function test_a_refund_stuck_in_refund_pending_is_requested_again(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        // State left behind by an outage: refund wanted, never completed.
        DB::table('orders')->where('id', $id)->update(['status' => 'CANCELLED', 'payment_status' => PaymentStatus::RefundPending->value]);
        DB::table('payments')->where('id', $payment->id)->update(['status' => PaymentStatus::RefundPending->value, 'provider_payment_id' => 'pay_x']);

        $this->travel(11)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutputToContain('refunds re-requested 1');

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'REFUNDED']);
        $this->assertDatabaseHas('orders', ['id' => $id, 'payment_status' => 'REFUNDED']);
    }
}
