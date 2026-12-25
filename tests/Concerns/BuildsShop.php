<?php

namespace Tests\Concerns;

use App\Models\Address;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** Test helpers that drive the real HTTP API, so tests exercise routing, validation, services and DB together. */
trait BuildsShop
{
    /** @return array{0: Restaurant, 1: MenuItem} */
    protected function makeShop(int $pricePaise = 10000, ?int $stock = null): array
    {
        $restaurant = Restaurant::factory()->create();
        $item = MenuItem::factory()->create([
            'restaurant_id' => $restaurant->id,
            'price_paise' => $pricePaise,
            'stock' => $stock,
        ]);

        return [$restaurant, $item];
    }

    protected function loginAs(User $user): void
    {
        Sanctum::actingAs($user, ['*']);
    }

    protected function addToCart(User $user, MenuItem $item, int $qty = 1): TestResponse
    {
        $this->loginAs($user);

        return $this->putJson('/api/v1/cart/items', ['menu_item_id' => $item->id, 'quantity' => $qty]);
    }

    protected function checkout(User $user, array $overrides = [], ?string $key = null): TestResponse
    {
        $this->loginAs($user);
        $address = Address::where('user_id', $user->id)->first() ?? Address::factory()->create(['user_id' => $user->id]);

        return $this->postJson(
            '/api/v1/orders',
            array_merge(['address_id' => $address->id, 'payment_method' => 'cod'], $overrides),
            ['Idempotency-Key' => $key ?? Str::random(20)],
        );
    }

    protected function placeOrder(User $user, MenuItem $item, int $qty = 1, array $overrides = [], ?string $key = null): TestResponse
    {
        $this->addToCart($user, $item, $qty)->assertOk();

        return $this->checkout($user, $overrides, $key);
    }

    protected function signedWebhook(array $payload, string $eventId, string $secret = 'test-secret'): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/v1/webhooks/payments', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
        ], $body);
    }

    protected function capturedPayload(string $providerOrderId, int $amount, string $paymentId = 'pay_test_1'): array
    {
        return ['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => $paymentId, 'order_id' => $providerOrderId, 'amount' => $amount, 'status' => 'captured',
        ]]]];
    }
}
