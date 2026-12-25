<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\TrackingPoint;
use App\Models\User;
use App\Services\OrderStateMachine;
use Illuminate\Console\Command;

class SimulateDelivery extends Command
{
    protected $signature = 'delivery:simulate {reference} {--steps=8} {--delay=2 : seconds between GPS pings}';

    protected $description = 'Demo helper: walk a PLACED order through to DELIVERED, emitting GPS points along the way.';

    public function handle(OrderStateMachine $machine): int
    {
        $order = Order::with('restaurant')->where('reference', $this->argument('reference'))->first();
        $admin = User::where('role', Role::Admin->value)->first();
        $courier = User::where('role', Role::Delivery->value)->first();

        if (! $order || ! $admin || ! $courier) {
            $this->error('Need an existing order plus seeded admin and delivery users.');

            return self::FAILURE;
        }

        $machine->transition($order, OrderStatus::Accepted, $admin);
        $machine->transition($order, OrderStatus::Preparing, $admin);
        $order = $machine->transition($order, OrderStatus::OutForDelivery, $courier);

        $steps = max(2, (int) $this->option('steps'));
        $fromLat = (float) ($order->restaurant->latitude ?? 12.9165);
        $fromLng = (float) ($order->restaurant->longitude ?? 79.1325);
        $toLat = (float) ($order->delivery_latitude ?? $fromLat + 0.01);
        $toLng = (float) ($order->delivery_longitude ?? $fromLng + 0.01);

        for ($i = 1; $i <= $steps; $i++) {
            $t = $i / $steps;
            TrackingPoint::create([
                'order_id' => $order->id,
                'latitude' => $fromLat + ($toLat - $fromLat) * $t,
                'longitude' => $fromLng + ($toLng - $fromLng) * $t,
                'recorded_at' => now(),
            ]);
            $this->line("GPS ping {$i}/{$steps}");
            sleep((int) $this->option('delay'));
        }

        $machine->transition($order, OrderStatus::Delivered, $courier);
        $this->info('Delivered.');

        return self::SUCCESS;
    }
}
