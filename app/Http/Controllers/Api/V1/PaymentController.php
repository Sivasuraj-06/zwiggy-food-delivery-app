<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyPaymentRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** POST /orders/{id}/payment : create (or resume) the provider-side order and return checkout config. */
    public function initiate(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $payment = $this->payments->initiate($order);

        return response()->json(['data' => [
            'payment' => new PaymentResource($payment),
            'checkout' => $this->payments->publicConfig(),
        ]], 201);
    }

    /** POST /orders/{id}/payment/verify : verify the signature returned by the checkout widget. */
    public function verify(VerifyPaymentRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $payment = $this->payments->confirmCheckout(
            $order,
            $request->validated('provider_order_id'),
            $request->validated('provider_payment_id'),
            $request->validated('signature'),
        );

        return response()->json(['data' => [
            'payment' => new PaymentResource($payment),
            'order' => new OrderResource($order->refresh()),
        ]]);
    }
}
