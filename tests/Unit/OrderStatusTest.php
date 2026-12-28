<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_happy_path_is_allowed_step_by_step(): void
    {
        $path = [
            OrderStatus::PendingPayment, OrderStatus::Placed, OrderStatus::Accepted,
            OrderStatus::Preparing, OrderStatus::OutForDelivery, OrderStatus::Delivered,
        ];

        for ($i = 0; $i < count($path) - 1; $i++) {
            $this->assertTrue($path[$i]->canTransitionTo($path[$i + 1]), "{$path[$i]->value} -> {$path[$i + 1]->value}");
        }
    }

    public function test_steps_cannot_be_skipped_or_reversed(): void
    {
        $this->assertFalse(OrderStatus::Placed->canTransitionTo(OrderStatus::Delivered));
        $this->assertFalse(OrderStatus::Placed->canTransitionTo(OrderStatus::Preparing));
        $this->assertFalse(OrderStatus::Preparing->canTransitionTo(OrderStatus::Placed));
        $this->assertFalse(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Accepted));
    }

    public function test_terminal_states_have_no_exits(): void
    {
        $this->assertTrue(OrderStatus::Delivered->isTerminal());
        $this->assertTrue(OrderStatus::Cancelled->isTerminal());
        $this->assertFalse(OrderStatus::Placed->isTerminal());
        $this->assertSame([], OrderStatus::Delivered->next());
    }

    public function test_cancellation_is_not_possible_once_out_for_delivery(): void
    {
        $this->assertFalse(OrderStatus::OutForDelivery->canTransitionTo(OrderStatus::Cancelled));
        $this->assertTrue(OrderStatus::Preparing->canTransitionTo(OrderStatus::Cancelled));
    }

    public function test_customers_can_only_cancel_before_the_kitchen_accepts(): void
    {
        $this->assertTrue(OrderStatus::PendingPayment->isCustomerCancellable());
        $this->assertTrue(OrderStatus::Placed->isCustomerCancellable());
        $this->assertFalse(OrderStatus::Accepted->isCustomerCancellable());
    }
}
