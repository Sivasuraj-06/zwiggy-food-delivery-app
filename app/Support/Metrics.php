<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Minimal Prometheus-style request metrics kept in the cache. The label space is fixed (status class, histogram
 * bucket), so there is no registry to corrupt. With Redis the counters are atomic; with the file store they are
 * approximate under heavy concurrency, which is fine for dashboards.
 */
class Metrics
{
    /** Upper bounds in seconds. */
    public const BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0];

    public static function observeRequest(int $status, float $seconds): void
    {
        Cache::increment('metrics:http:total:'.intdiv($status, 100).'xx');
        Cache::increment('metrics:http:count');
        Cache::increment('metrics:http:sum_us', (int) round($seconds * 1_000_000));

        foreach (self::BUCKETS as $i => $upper) {
            if ($seconds <= $upper) {
                Cache::increment("metrics:http:bucket:{$i}");

                return;   // stored non-cumulative: summed at scrape time
            }
        }
        // slower than the largest bucket: only counted in +Inf (= count)
    }

    public static function render(array $orderCounts, array $outbox, int $pendingPayments): string
    {
        $out = [];

        $out[] = '# HELP zwiggy_http_requests_total HTTP responses by status class.';
        $out[] = '# TYPE zwiggy_http_requests_total counter';
        foreach (['2xx', '3xx', '4xx', '5xx'] as $class) {
            $out[] = 'zwiggy_http_requests_total{status_class="'.$class.'"} '.(int) Cache::get("metrics:http:total:{$class}", 0);
        }

        $out[] = '# HELP zwiggy_http_request_duration_seconds Request latency.';
        $out[] = '# TYPE zwiggy_http_request_duration_seconds histogram';
        $cumulative = 0;
        foreach (self::BUCKETS as $i => $upper) {
            $cumulative += (int) Cache::get("metrics:http:bucket:{$i}", 0);
            $out[] = 'zwiggy_http_request_duration_seconds_bucket{le="'.rtrim(rtrim(number_format($upper, 3, '.', ''), '0'), '.').'"} '.$cumulative;
        }
        $count = (int) Cache::get('metrics:http:count', 0);
        $out[] = 'zwiggy_http_request_duration_seconds_bucket{le="+Inf"} '.$count;
        $out[] = 'zwiggy_http_request_duration_seconds_sum '.round(((int) Cache::get('metrics:http:sum_us', 0)) / 1_000_000, 6);
        $out[] = 'zwiggy_http_request_duration_seconds_count '.$count;

        $out[] = '# HELP zwiggy_orders Orders by status.';
        $out[] = '# TYPE zwiggy_orders gauge';
        foreach ($orderCounts as $status => $n) {
            $out[] = 'zwiggy_orders{status="'.$status.'"} '.$n;
        }

        $out[] = '# HELP zwiggy_outbox_pending Outbox events waiting for delivery.';
        $out[] = '# TYPE zwiggy_outbox_pending gauge';
        $out[] = 'zwiggy_outbox_pending '.$outbox['pending'];
        $out[] = '# HELP zwiggy_outbox_parked Outbox events given up on (need a human).';
        $out[] = '# TYPE zwiggy_outbox_parked gauge';
        $out[] = 'zwiggy_outbox_parked '.$outbox['parked'];
        $out[] = '# HELP zwiggy_outbox_oldest_pending_age_seconds Age of the oldest undelivered outbox event.';
        $out[] = '# TYPE zwiggy_outbox_oldest_pending_age_seconds gauge';
        $out[] = 'zwiggy_outbox_oldest_pending_age_seconds '.$outbox['oldest_pending_age_seconds'];

        $out[] = '# HELP zwiggy_payments_pending Payments awaiting confirmation.';
        $out[] = '# TYPE zwiggy_payments_pending gauge';
        $out[] = 'zwiggy_payments_pending '.$pendingPayments;

        return implode("\n", $out)."\n";
    }
}
