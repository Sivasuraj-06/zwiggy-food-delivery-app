<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OutboxEvent;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use App\Services\OrderStateMachine;
use App\Services\Outbox\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class OutboxTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_placing_an_order_records_the_event_and_delivers_it_after_commit(): void
    {
        Notification::fake();
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();

        $this->placeOrder($customer, $item)->assertCreated();

        $row = OutboxEvent::where('type', Outbox::ORDER_PLACED)->sole();
        $this->assertNotNull($row->processed_at);
        Notification::assertSentToTimes($customer, OrderStatusNotification::class, 1);
    }

    public function test_status_changes_are_recorded_by_the_state_machine(): void
    {
        Notification::fake();
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        app(OrderStateMachine::class)->transition(Order::findOrFail($id), OrderStatus::Cancelled, null, 'test');

        $row = OutboxEvent::where('type', Outbox::ORDER_STATUS_CHANGED)->sole();
        // assertEquals, not assertSame: MySQL's JSON type reorders object keys, SQLite keeps them as written.
        $this->assertEquals(['order_id' => $id, 'from' => 'PLACED', 'to' => 'CANCELLED'], $row->payload);
        $this->assertNotNull($row->processed_at);
        Notification::assertSentToTimes($customer, OrderStatusNotification::class, 2);   // placed + cancelled
    }

    public function test_an_event_committed_but_never_published_is_delivered_by_the_sweep(): void
    {
        Notification::fake();
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $id = $this->placeOrder($customer, $item)->json('data.id');

        // The process died right after commit: the row exists, nobody published it.
        $row = OutboxEvent::create([
            'type' => Outbox::ORDER_STATUS_CHANGED,
            'payload' => ['order_id' => $id, 'from' => 'PLACED', 'to' => 'ACCEPTED'],
            'available_at' => now(),
        ]);
        $this->assertNull($row->processed_at);

        $this->artisan('outbox:publish')->assertSuccessful();

        $this->assertNotNull($row->fresh()->processed_at);
        Notification::assertSentToTimes($customer, OrderStatusNotification::class, 2);
    }

    public function test_a_rolled_back_transaction_leaves_no_outbox_row(): void
    {
        try {
            DB::transaction(function () {
                app(Outbox::class)->record(Outbox::ORDER_PLACED, ['order_id' => 1]);

                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, OutboxEvent::count());
    }

    public function test_a_failing_event_backs_off_then_is_parked_after_max_attempts(): void
    {
        config(['zwiggy.outbox.max_attempts' => 3]);
        $row = OutboxEvent::create(['type' => 'nonsense.event', 'payload' => [], 'available_at' => now()]);

        $this->artisan('outbox:publish')->assertSuccessful();
        $row->refresh();
        $this->assertSame(1, $row->attempts);
        $this->assertNull($row->processed_at);
        $this->assertNull($row->failed_at);
        $this->assertTrue($row->available_at->isFuture());
        $this->assertStringContainsString('Unknown outbox event type', $row->last_error);

        // Not due yet: a second run must not touch it.
        $this->artisan('outbox:publish')->assertSuccessful();
        $this->assertSame(1, $row->fresh()->attempts);

        foreach ([2, 3] as $attempt) {
            DB::table('outbox_events')->update(['available_at' => now()->subSecond()]);
            $this->artisan('outbox:publish')->assertSuccessful();
            $this->assertSame($attempt, $row->fresh()->attempts);
        }

        $this->assertNotNull($row->fresh()->failed_at, 'parked for a human after max attempts');

        DB::table('outbox_events')->update(['available_at' => now()->subSecond()]);
        $this->artisan('outbox:publish')->assertSuccessful();
        $this->assertSame(3, $row->fresh()->attempts, 'parked rows are never retried automatically');
    }

    public function test_a_row_leased_by_another_publisher_is_skipped_until_the_lease_expires(): void
    {
        $row = OutboxEvent::create([
            'type' => Outbox::ORDER_PLACED,
            'payload' => ['order_id' => 999999],   // order no longer exists: handler is a harmless no-op
            'available_at' => now(),
            'locked_until' => now()->addMinutes(2),
        ]);

        $this->artisan('outbox:publish')->assertSuccessful();
        $this->assertNull($row->fresh()->processed_at, 'someone else holds the lease');

        $this->travel(3)->minutes();
        $this->artisan('outbox:publish')->assertSuccessful();
        $this->assertNotNull($row->fresh()->processed_at, 'lease expired: the crashed publisher no longer blocks delivery');
    }
}
