<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Outbox\OutboxPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness probe. 503 only when the app genuinely cannot serve (database or cache down), so an orchestrator
 * stops routing traffic to it. A growing outbox backlog is reported as "degraded" (200): worth alerting on,
 * but restarting the app would not fix it. (`/up` is the cheap liveness probe: it never touches dependencies.)
 */
class HealthController extends Controller
{
    public function __invoke(OutboxPublisher $outbox): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function () {
                $key = 'health:'.Str::random(8);
                Cache::put($key, '1', 10);
                $ok = Cache::get($key) === '1';
                Cache::forget($key);

                if (! $ok) {
                    throw new \RuntimeException('cache round trip failed');
                }
            }),
        ];

        $down = collect($checks)->contains(fn ($c) => $c['status'] !== 'ok');
        $status = $down ? 'down' : 'ok';

        if (! $down) {
            try {
                $backlog = $outbox->backlog();
                $checks['outbox'] = ['status' => 'ok'] + $backlog;

                if ($backlog['parked'] > 0 || $backlog['oldest_pending_age_seconds'] > 300) {
                    $checks['outbox']['status'] = 'degraded';
                    $status = 'degraded';
                }
            } catch (Throwable) {
                $checks['outbox'] = ['status' => 'unknown'];
            }
        }

        return response()->json(['status' => $status, 'checks' => $checks, 'time' => now()->toIso8601String()], $down ? 503 : 200);
    }

    /** @return array{status: 'ok'|'down'} */
    private function check(callable $probe): array
    {
        try {
            $probe();

            return ['status' => 'ok'];
        } catch (Throwable $e) {
            Log::error('health.check_failed', ['error' => $e->getMessage()]);

            return ['status' => 'down'];   // never leak the exception text to an unauthenticated caller
        }
    }
}
