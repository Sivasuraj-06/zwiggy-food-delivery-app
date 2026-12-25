<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlaceOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\OrderStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly OrderStateMachine $machine) {}

    /** GET /orders : the customer's own order history. */
    public function index(Request $request)
    {
        $request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)]]);

        $orders = Order::with(['restaurant', 'items'])
            ->where('user_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    /** POST /orders (requires Idempotency-Key header). 201 on create, 200 + Idempotent-Replay: true on retry. */
    public function store(PlaceOrderRequest $request, OrderService $orders): JsonResponse
    {
        [$order, $created] = $orders->place(
            $request->user(),
            $request->safe()->only(['address_id', 'payment_method', 'coupon_code', 'eco_packaging']),
            $request->validated('idempotency_key'),
        );

        return (new OrderResource($order->load('histories')))
            ->response()
            ->setStatusCode($created ? 201 : 200)
            ->header('Idempotent-Replay', $created ? 'false' : 'true');
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);
        app(\App\Services\Geocoder::class)->fillOrder($order);

        return new OrderResource($order->load(['restaurant', 'items', 'histories']));
    }

    public function cancel(Request $request, Order $order): OrderResource
    {
        Gate::authorize('view', $order);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:250']]);

        $order = $this->machine->transition($order, OrderStatus::Cancelled, $request->user(), $data['reason'] ?? 'Cancelled by user');

        return new OrderResource($order->load(['restaurant', 'items', 'histories']));
    }

    /** PATCH /orders/{id}/status : the single entry point for every lifecycle change (RBAC enforced by the state machine). */
    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        $order = $this->machine->transition(
            $order,
            OrderStatus::from($request->validated('status')),
            $request->user(),
            $request->validated('note'),
        );

        return new OrderResource($order->load(['restaurant', 'items', 'histories']));
    }

    public function invoice(Order $order, InvoiceService $invoices): Response
    {
        Gate::authorize('view', $order);

        return response($invoices->render($order), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** GET /owner/orders : the kitchen queue for the owner's restaurants (admins see everything). */
    public function queue(Request $request)
    {
        $request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)], 'per_page' => ['nullable', 'integer', 'between:1,50']]);
        $user = $request->user();

        $orders = Order::with(['restaurant', 'items'])
            ->when(! $user->hasRole(Role::Admin), fn ($q) => $q
                ->whereIn('restaurant_id', $user->restaurants()->select('id'))
                ->where('status', '!=', OrderStatus::PendingPayment->value))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 20));

        return OrderResource::collection($orders);
    }

    /** GET /delivery/orders : what the courier is carrying now, plus their last few completed drops. */
    public function mine(Request $request)
    {
        $orders = Order::with(['restaurant', 'items'])
            ->where('delivery_partner_id', $request->user()->id)
            ->where(fn ($q) => $q
                ->where('status', OrderStatus::OutForDelivery->value)
                ->orWhere(fn ($q) => $q->where('status', OrderStatus::Delivered->value)->where('delivered_at', '>=', now()->subDay())))
            ->orderByRaw("status = 'OUT_FOR_DELIVERY' desc")
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return OrderResource::collection($orders);
    }

    /** GET /delivery/available : orders ready for pickup that no courier has claimed yet. */
    public function available()
    {
        $orders = Order::with(['restaurant', 'items'])
            ->where('status', OrderStatus::Preparing->value)
            ->whereNull('delivery_partner_id')
            ->orderBy('id')
            ->paginate(20);

        return OrderResource::collection($orders);
    }
}
