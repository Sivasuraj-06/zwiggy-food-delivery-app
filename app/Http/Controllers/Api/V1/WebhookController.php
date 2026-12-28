<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    /**
     * POST /webhooks/payments : unauthenticated by design, authenticated by HMAC signature over the RAW body.
     * Must read getContent() (not parsed JSON): re-encoding would change bytes and break the signature.
     */
    public function handle(Request $request, PaymentService $payments): JsonResponse
    {
        $result = $payments->handleWebhook(
            $request->getContent(),
            $request->header('X-Razorpay-Signature'),
            $request->header('X-Razorpay-Event-Id'),
        );

        return response()->json(['status' => $result]);
    }
}
