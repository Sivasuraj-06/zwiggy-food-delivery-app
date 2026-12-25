<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    /** @return array{0: User, 1: int, 2: Payment} customer, order id, pending payment */
    private function onlineOrder(int $price = 10000, ?int $stock = null, int $qty = 1): array
    {
        [, $item] = $this->makeShop($price, $stock);
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item, $qty, ['payment_method' => 'online'])->assertCreated()->json('data.id');

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/payment")->assertCreated()->assertJsonPath('data.checkout.provider', 'simulated');

        return [$customer, $id, Payment::where('order_id', $id)->firstOrFail()];
    }

    public function test_initiating_twice_reuses_the_pending_payment(): void
    {
        [$customer, $id, $payment] = $this->onlineOrder();

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/payment")->assertCreated()->assertJsonPath('data.payment.id', $payment->id);
        $this->assertSame(1, Payment::count());
    }

    public function test_cod_orders_cannot_be_paid_online(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->postJson("/api/v1/orders/{$id}/payment")->assertStatus(409)->assertJsonPath('error.code', 'NOT_ONLINE_ORDER');
    }

    public function test_signed_webhook_places_the_order_exactly_once(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $payload = $this->capturedPayload($payment->provider_order_id, $payment->amount_paise);

        $this->signedWebhook($payload, 'evt_1')->assertOk()->assertJsonPath('status', 'processed');

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PLACED', 'payment_status' => 'PAID']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'PAID', 'provider_payment_id' => 'pay_test_1']);
        $histories = \App\Models\OrderStatusHistory::where('order_id', $id)->count();

        // Provider retries the very same event: deduplicated.
        $this->signedWebhook($payload, 'evt_1')->assertOk()->assertJsonPath('status', 'duplicate');
        // A different event id for an already-paid payment: processed but changes nothing.
        $this->signedWebhook($payload, 'evt_2')->assertOk();

        $this->assertSame($histories, \App\Models\OrderStatusHistory::where('order_id', $id)->count());
        $this->assertDatabaseCount('webhook_events', 2);
    }

    public function test_unsigned_or_wrongly_signed_webhooks_are_rejected(): void
    {
        [, $id, $payment] = $this->onlineOrder();
        $payload = $this->capturedPayload($payment->provider_order_id, $payment->amount_paise);

        $this->signedWebhook($payload, 'evt_x', 'wrong-secret')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_SIGNATURE');
        $this->postJson('/api/v1/webhooks/payments', $payload)->assertStatus(401);

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_amount_mismatch_never_marks_an_order_paid(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        $this->signedWebhook($this->capturedPayload($payment->provider_order_id, 100), 'evt_cheat')->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'FAILED', 'failure_reason' => 'AMOUNT_MISMATCH']);
    }

    public function test_checkout_signature_verification(): void
    {
        [$customer, $id, $payment] = $this->onlineOrder();
        $this->loginAs($customer);

        $this->postJson("/api/v1/orders/{$id}/payment/verify", [
            'provider_order_id' => $payment->provider_order_id, 'provider_payment_id' => 'pay_9', 'signature' => 'forged',
        ])->assertStatus(400)->assertJsonPath('error.code', 'INVALID_SIGNATURE');

        $good = hash_hmac('sha256', $payment->provider_order_id.'|pay_9', 'test-secret');
        $this->postJson("/api/v1/orders/{$id}/payment/verify", [
            'provider_order_id' => $payment->provider_order_id, 'provider_payment_id' => 'pay_9', 'signature' => $good,
        ])->assertOk()->assertJsonPath('data.order.status', 'PLACED')->assertJsonPath('data.payment.status', 'PAID');
    }

    public function test_cancelling_a_paid_order_refunds_it(): void
    {
        [$customer, $id, $payment] = $this->onlineOrder();
        $this->signedWebhook($this->capturedPayload($payment->provider_order_id, $payment->amount_paise), 'evt_1')->assertOk();

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');

        // Queue is `sync` in tests, so the refund job has already run.
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'REFUNDED']);
        $this->assertDatabaseHas('orders', ['id' => $id, 'payment_status' => 'REFUNDED']);
        $this->assertNotNull(Payment::find($payment->id)->refund_id);
    }

    public function test_a_payment_from_another_provider_is_closed_locally_instead_of_failing_forever(): void
    {
        [$customer, $id, $payment] = $this->onlineOrder();
        $this->signedWebhook($this->capturedPayload($payment->provider_order_id, $payment->amount_paise), 'evt_2')->assertOk();
        Payment::whereKey($payment->id)->update(['provider' => 'razorpay']);   // active gateway in tests is the simulated one

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/cancel")->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'REFUNDED', 'refund_id' => 'void-razorpay']);
        $this->assertDatabaseHas('orders', ['id' => $id, 'payment_status' => 'REFUNDED']);
    }

    public function test_unpaid_orders_expire_and_release_their_stock(): void
    {
        [, $item] = $this->makeShop(10000, 3);
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item, 2, ['payment_method' => 'online'])->json('data.id');
        $this->assertSame(1, $item->fresh()->stock);

        $this->travel(16)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'CANCELLED', 'payment_status' => 'FAILED']);
        $this->assertSame(3, $item->fresh()->stock);
    }

    public function test_recent_unpaid_orders_are_left_alone(): void
    {
        [, $item] = $this->makeShop();
        $id = $this->placeOrder(User::factory()->create(), $item, 1, ['payment_method' => 'online'])->json('data.id');

        $this->travel(5)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'PENDING_PAYMENT']);
    }

    public function test_money_arriving_after_expiry_is_refunded_automatically(): void
    {
        [, $id, $payment] = $this->onlineOrder();

        $this->travel(16)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertSame('CANCELLED', Order::find($id)->status->value);

        // The customer's bank confirms payment after we already gave up on the order.
        $this->signedWebhook($this->capturedPayload($payment->provider_order_id, $payment->amount_paise), 'evt_late')->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'CANCELLED', 'payment_status' => 'REFUNDED']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'REFUNDED']);
    }
}
