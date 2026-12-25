<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    private const NOT_REVENUE = "('CANCELLED','PENDING_PAYMENT')";

    /** GET /admin/analytics/summary?from=YYYY-MM-DD&to=YYYY-MM-DD */
    public function summary(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $data = Cache::remember('analytics:summary:'.md5($from.$to), 60, function () use ($from, $to) {
            $totals = DB::selectOne(
                'SELECT COUNT(*) AS orders, COALESCE(SUM(total_paise), 0) AS revenue_paise, COALESCE(AVG(total_paise), 0) AS avg_order_paise
                   FROM orders
                  WHERE status NOT IN '.self::NOT_REVENUE.' AND placed_at BETWEEN ? AND ?',
                [$from, $to]
            );

            $byStatus = DB::select(
                'SELECT status, COUNT(*) AS n FROM orders WHERE created_at BETWEEN ? AND ? GROUP BY status ORDER BY n DESC',
                [$from, $to]
            );
            $created = array_sum(array_map(fn ($r) => (int) $r->n, $byStatus));
            $cancelled = (int) collect($byStatus)->firstWhere('status', 'CANCELLED')?->n;

            // DENSE_RANK() window function: leaderboard of restaurants by revenue.
            $top = DB::select(
                'SELECT r.id, r.name, COUNT(o.id) AS order_count, SUM(o.total_paise) AS revenue_paise,
                        DENSE_RANK() OVER (ORDER BY SUM(o.total_paise) DESC) AS revenue_rank
                   FROM orders o
                   JOIN restaurants r ON r.id = o.restaurant_id
                  WHERE o.status NOT IN '.self::NOT_REVENUE.' AND o.placed_at BETWEEN ? AND ?
               GROUP BY r.id, r.name
               ORDER BY revenue_rank, r.id
                  LIMIT 10',
                [$from, $to]
            );

            return [
                'orders' => (int) $totals->orders,
                'revenue_paise' => (int) $totals->revenue_paise,
                'avg_order_paise' => (int) round((float) $totals->avg_order_paise),
                'cancellation_rate' => $created > 0 ? round($cancelled / $created, 4) : 0.0,
                'status_breakdown' => array_map(fn ($r) => ['status' => $r->status, 'count' => (int) $r->n], $byStatus),
                'top_restaurants' => array_map(fn ($r) => [
                    'id' => (int) $r->id,
                    'name' => $r->name,
                    'orders' => (int) $r->order_count,
                    'revenue_paise' => (int) $r->revenue_paise,
                    'rank' => (int) $r->revenue_rank,
                ], $top),
            ];
        });

        return response()->json(['data' => ['from' => $from, 'to' => $to] + $data]);
    }

    /** GET /admin/analytics/revenue-daily : daily revenue with a running total (SUM() OVER window). */
    public function revenueDaily(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $rows = DB::select(
            'SELECT order_date, order_count, revenue_paise, SUM(revenue_paise) OVER (ORDER BY order_date) AS cumulative_paise
               FROM (
                    SELECT DATE(placed_at) AS order_date, COUNT(*) AS order_count, SUM(total_paise) AS revenue_paise
                      FROM orders
                     WHERE status NOT IN '.self::NOT_REVENUE.' AND placed_at BETWEEN ? AND ?
                  GROUP BY DATE(placed_at)
               ) d
           ORDER BY order_date',
            [$from, $to]
        );

        return response()->json(['data' => array_map(fn ($r) => [
            'date' => (string) $r->order_date,
            'orders' => (int) $r->order_count,
            'revenue_paise' => (int) $r->revenue_paise,
            'cumulative_paise' => (int) $r->cumulative_paise,
        ], $rows)]);
    }

    /** GET /admin/export/orders.csv : streamed in chunks (constant memory), formula-injection safe. */
    public function exportOrders(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['reference', 'restaurant', 'status', 'payment_method', 'payment_status', 'total_inr', 'placed_at'], ',', '"', '\\');

            Order::with('restaurant')
                ->whereBetween('created_at', [$from, $to])
                ->chunkById(500, function ($orders) use ($out) {
                    foreach ($orders as $o) {
                        fputcsv($out, array_map([self::class, 'safeCell'], [
                            $o->reference,
                            $o->restaurant->name ?? '',
                            $o->status->value,
                            $o->payment_method->value,
                            $o->payment_status->value,
                            number_format($o->total_paise / 100, 2, '.', ''),
                            $o->placed_at?->toDateTimeString() ?? '',
                        ]), ',', '"', '\\');
                    }
                });

            fclose($out);
        }, 'orders.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralise spreadsheet formula injection (=, +, -, @ at the start of a cell). */
    public static function safeCell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** @return array{0: string, 1: string} inclusive [from 00:00:00, to 23:59:59] */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = Carbon::parse($data['to'] ?? now()->toDateString())->endOfDay();
        $from = Carbon::parse($data['from'] ?? $to->copy()->subDays(29)->toDateString())->startOfDay();

        return [$from->toDateTimeString(), $to->toDateTimeString()];
    }
}
