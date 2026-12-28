<?php

namespace App\Http\Middleware;

use App\Support\Metrics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Counts requests and latency for GET /api/v1/metrics. Never allowed to break or slow a request on failure. */
class RecordMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = config('zwiggy.metrics.requests');
        if ($enabled === null) {
            $enabled = in_array(config('cache.default'), ['redis', 'memcached', 'array'], true);
        }
        if (! $enabled) {
            return $next($request);
        }

        $start = hrtime(true);
        $response = $next($request);

        if (! $request->is('api/v1/metrics', 'api/v1/health')) {
            try {
                Metrics::observeRequest($response->getStatusCode(), (hrtime(true) - $start) / 1e9);
            } catch (Throwable) {
                // metrics are best effort
            }
        }

        return $response;
    }
}
