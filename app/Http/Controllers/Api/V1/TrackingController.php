<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\TrackingPointRequest;
use App\Models\Order;
use App\Models\TrackingPoint;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrackingController extends Controller
{
    /** GET /orders/{id}/tracking : snapshot (status, ETA, last known courier position). */
    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return response()->json(['data' => $this->snapshot($order)]);
    }

    /** POST /delivery/orders/{id}/location : the assigned courier pushes a GPS ping while out for delivery. */
    public function store(TrackingPointRequest $request, Order $order): JsonResponse
    {
        if ($order->delivery_partner_id !== $request->user()->id) {
            throw ApiException::forbidden('NOT_YOUR_ORDER', 'This order is not assigned to you.');
        }
        if ($order->status !== OrderStatus::OutForDelivery) {
            throw ApiException::conflict('NOT_OUT_FOR_DELIVERY', 'Location can only be sent while out for delivery.');
        }

        TrackingPoint::create([
            'order_id' => $order->id,
            'latitude' => $request->validated('latitude'),
            'longitude' => $request->validated('longitude'),
            'recorded_at' => now(),
        ]);

        return response()->json(['message' => 'Location recorded.'], 201);
    }

    /**
     * GET /orders/{id}/stream : Server-Sent Events. Emits `status` and `location` events as they change,
     * for up to ~55s per connection (EventSource/fetch clients reconnect automatically).
     * Needs a long-lived worker (php-fpm pool / Octane); send the Bearer token via fetch-based SSE.
     */
    public function stream(Order $order): StreamedResponse
    {
        Gate::authorize('view', $order);
        $orderId = $order->id;

        return response()->stream(function () use ($orderId) {
            $lastStatus = null;
            $lastPointId = 0;
            $deadline = time() + 55;

            while (time() < $deadline && ! connection_aborted()) {
                $current = Order::find($orderId);
                $point = TrackingPoint::where('order_id', $orderId)->orderByDesc('id')->first();

                if ($current && $current->status->value !== $lastStatus) {
                    $lastStatus = $current->status->value;
                    echo "event: status\ndata: ".json_encode(['status' => $lastStatus])."\n\n";
                }
                if ($point && $point->id > $lastPointId) {
                    $lastPointId = $point->id;
                    echo "event: location\ndata: ".json_encode(['latitude' => $point->latitude, 'longitude' => $point->longitude])."\n\n";
                }

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();

                if ($current && $current->status->isTerminal()) {
                    break;
                }
                sleep(2);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(Order $order): array
    {
        app(\App\Services\Geocoder::class)->fillOrder($order);
        $order->loadMissing('restaurant');
        $point = TrackingPoint::where('order_id', $order->id)->orderByDesc('id')->first();
        $restaurant = $order->restaurant;
        $hasDestination = $order->delivery_latitude !== null && $order->delivery_longitude !== null;

        $km = null;
        if ($point && $hasDestination) {
            $km = round(Geo::km($point->latitude, $point->longitude, $order->delivery_latitude, $order->delivery_longitude), 1);
        }

        return [
            'status' => $order->status->value,
            'eta_minutes' => ['min' => $order->eta_min_minutes, 'max' => $order->eta_max_minutes],
            'courier_location' => $point ? [
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
                'recorded_at' => $point->recorded_at->toIso8601String(),
            ] : null,
            'restaurant' => $restaurant && $restaurant->latitude !== null ? [
                'name' => $restaurant->name,
                'cuisine' => $restaurant->cuisine,
                'latitude' => $restaurant->latitude,
                'longitude' => $restaurant->longitude,
            ] : null,
            'destination' => $hasDestination ? [
                'latitude' => $order->delivery_latitude,
                'longitude' => $order->delivery_longitude,
            ] : null,
            'courier_distance_km' => $km,
            'courier_minutes_away' => $km !== null ? Geo::minutes($km) : null,
        ];
    }
}
