<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private function moveOrder(User $actor, int $orderId, string $to)
    {
        $this->loginAs($actor);

        return $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => $to]);
    }

    public function test_customer_can_cancel_a_placed_order_and_stock_comes_back(): void
    {
        [, $item] = $this->makeShop(10000, 5);
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item, 2)->json('data.id');
        $this->assertSame(3, MenuItem::find($item->id)->stock);

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/cancel", ['reason' => 'Changed my mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancel_reason', 'Changed my mind');

        $this->assertSame(5, MenuItem::find($item->id)->stock);
        $this->assertDatabaseCount('order_status_histories', 2);   // created + cancelled
    }

    public function test_customer_cannot_cancel_once_the_kitchen_accepted(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->moveOrder($restaurant->owner, $id, 'ACCEPTED')->assertOk();

        $this->loginAs($customer);
        $this->postJson("/api/v1/orders/{$id}/cancel")->assertStatus(403)->assertJsonPath('error.code', 'TRANSITION_FORBIDDEN');
    }

    public function test_invalid_transitions_are_rejected_with_the_allowed_next_states(): void
    {
        [, $item] = $this->makeShop();
        $admin = User::factory()->role('admin')->create();
        $id = $this->placeOrder(User::factory()->create(), $item)->json('data.id');

        $this->moveOrder($admin, $id, 'DELIVERED')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_TRANSITION')
            ->assertJsonPath('error.details.allowed', ['ACCEPTED', 'CANCELLED']);
    }

    public function test_only_the_restaurants_own_owner_can_work_its_orders(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $id = $this->placeOrder(User::factory()->create(), $item)->json('data.id');
        $otherOwner = User::factory()->role('owner')->create();

        $this->moveOrder($otherOwner, $id, 'ACCEPTED')->assertStatus(403);
        $this->moveOrder($restaurant->owner, $id, 'ACCEPTED')->assertOk()->assertJsonPath('data.status', 'ACCEPTED');
    }

    public function test_owner_cannot_mark_an_order_delivered(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $id = $this->placeOrder(User::factory()->create(), $item)->json('data.id');
        $this->moveOrder($restaurant->owner, $id, 'ACCEPTED')->assertOk();
        $this->moveOrder($restaurant->owner, $id, 'PREPARING')->assertOk();

        $this->moveOrder($restaurant->owner, $id, 'OUT_FOR_DELIVERY')->assertStatus(403)->assertJsonPath('error.code', 'TRANSITION_FORBIDDEN');
    }

    public function test_customers_cannot_see_each_others_orders(): void
    {
        [, $item] = $this->makeShop();
        $id = $this->placeOrder(User::factory()->create(), $item)->json('data.id');

        $this->loginAs(User::factory()->create());
        $this->getJson("/api/v1/orders/{$id}")->assertStatus(403);
    }

    public function test_full_delivery_flow_with_courier_claim_tracking_and_cod_settlement(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $courier = User::factory()->role('delivery')->create();
        $rival = User::factory()->role('delivery')->create();

        $id = $this->placeOrder($customer, $item)->json('data.id');
        $this->moveOrder($restaurant->owner, $id, 'ACCEPTED')->assertOk();
        $this->moveOrder($restaurant->owner, $id, 'PREPARING')->assertOk();

        // Ready orders show up for couriers; the first to move it out for delivery claims it.
        $this->loginAs($courier);
        $this->getJson('/api/v1/delivery/available')->assertOk()->assertJsonCount(1, 'data');
        $this->moveOrder($courier, $id, 'OUT_FOR_DELIVERY')->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $id, 'delivery_partner_id' => $courier->id]);

        // A different courier can neither see nor finish it.
        $this->moveOrder($rival, $id, 'DELIVERED')->assertStatus(403);

        // GPS pings are visible to the customer.
        $this->loginAs($courier);
        $this->postJson("/api/v1/delivery/orders/{$id}/location", ['latitude' => 12.95, 'longitude' => 79.14])->assertCreated();
        $this->loginAs($rival);
        $this->postJson("/api/v1/delivery/orders/{$id}/location", ['latitude' => 1, 'longitude' => 1])->assertStatus(403);

        $this->loginAs($customer);
        $this->getJson("/api/v1/orders/{$id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.status', 'OUT_FOR_DELIVERY')
            ->assertJsonPath('data.courier_location.latitude', 12.95);

        $this->moveOrder($courier, $id, 'DELIVERED')
            ->assertOk()
            ->assertJsonPath('data.status', 'DELIVERED')
            ->assertJsonPath('data.payment_status', 'PAID');   // cash collected

        $this->assertDatabaseCount('order_status_histories', 5);
    }

    public function test_invoice_is_available_to_the_customer_only(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        $this->loginAs($customer);
        $this->get("/api/v1/orders/{$id}/invoice")->assertOk()->assertSee('Zwiggy Invoice', false);

        $this->loginAs(User::factory()->create());
        $this->getJson("/api/v1/orders/{$id}/invoice")->assertStatus(403);
    }

    public function test_order_history_lists_only_own_orders(): void
    {
        [, $item] = $this->makeShop();
        $mine = User::factory()->create();
        $this->placeOrder($mine, $item)->assertCreated();
        $this->placeOrder(User::factory()->create(), $item)->assertCreated();

        $this->loginAs($mine);
        $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');
    }
}
