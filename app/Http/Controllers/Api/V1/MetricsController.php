<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Outbox\OutboxPublisher;
use App\Support\Metrics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class MetricsController extends Controller
{
    public function __invoke(Request $request, OutboxPublisher $outbox): Response
    {
        $this->authorizeScrape($request);

        // Business gauges hit the database, so they are cached briefly: a scraper can never become a load source.
        $gauges = Cache::remember('metrics:gauges', 10, function () use ($outbox) {
            $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

            return [
                'orders' => collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])->all(),
                'outbox' => $outbox->backlog(),
                'payments_pending' => Payment::where('status', PaymentStatus::Pending->value)->count(),
            ];
        });

        return response(Metrics::render($gauges['orders'], $gauges['outbox'], $gauges['payments_pending']), 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }

    private function authorizeScrape(Request $request): void
    {
        $token = (string) config('zwiggy.metrics.token');

        if ($token === '') {
            if (app()->isProduction()) {
                throw ApiException::notFound('NOT_FOUND', 'Not found.');   // do not advertise it
            }

            return;   // local/testing: open for convenience
        }

        if (! hash_equals($token, (string) $request->bearerToken())) {
            throw new ApiException(401, 'UNAUTHENTICATED', 'Invalid metrics token.');
        }
    }
}
