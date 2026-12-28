<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Turns a street address into coordinates using OpenStreetMap's Nominatim search.
 *
 * It never throws: a missing result or a network problem returns null, and the caller simply saves the record
 * without a map point. Results are cached for a month, because the public Nominatim server is a shared
 * service (about one request a second, and an identifying User-Agent is required by its usage policy).
 * For heavy traffic point GEOCODER_URL at your own Nominatim or a paid geocoder with the same response shape.
 *
 * @return array{0: float, 1: float}|null
 */
class Geocoder
{
    /** @param  array<int, string|null>  $parts  address pieces, most specific first, e.g. [line1, line2, city, pincode] */
    public function locate(array $parts): ?array
    {
        if (! config('zwiggy.geocoding.enabled')) {
            return null;
        }

        $parts = array_values(array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== ''));
        if (! $parts) {
            return null;
        }

        // Try the full address first, then just the last two pieces (city and PIN), which almost always resolve.
        $queries = array_values(array_unique(array_filter([
            implode(', ', $parts),
            count($parts) > 2 ? implode(', ', array_slice($parts, -2)) : null,
        ])));

        foreach ($queries as $query) {
            $hit = $this->lookup($query);
            if ($hit) {
                return $hit;
            }
        }

        return null;
    }

    /** Fills in the map point of a saved address that was created before geocoding existed. Returns true if it changed. */
    public function fillAddress(\App\Models\Address $address): bool
    {
        if ($address->latitude !== null && $address->longitude !== null) {
            return false;
        }

        $point = $this->locate([$address->line1, $address->line2, $address->city, $address->pincode]);
        if (! $point) {
            return false;
        }

        $address->forceFill(['latitude' => $point[0], 'longitude' => $point[1]])->saveQuietly();

        return true;
    }

    /** Same for an order's delivery address, so older orders still get a destination on the map. */
    public function fillOrder(\App\Models\Order $order): bool
    {
        if ($order->delivery_latitude !== null && $order->delivery_longitude !== null) {
            return false;
        }

        $point = $this->locate([$order->delivery_line1, $order->delivery_line2, $order->delivery_city, $order->delivery_pincode]);
        if (! $point) {
            return false;
        }

        $order->forceFill(['delivery_latitude' => $point[0], 'delivery_longitude' => $point[1]])->saveQuietly();

        return true;
    }

    private function lookup(string $query): ?array
    {
        $key = 'geocode:'.sha1(mb_strtolower($query));

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached ?: null;                // [] is a remembered miss
        }

        try {
            $response = Http::timeout((int) config('zwiggy.geocoding.timeout'))
                ->withHeaders(['User-Agent' => config('zwiggy.geocoding.user_agent')])
                ->get(config('zwiggy.geocoding.url'), [
                    'q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => config('zwiggy.geocoding.country'),
                ]);
        } catch (\Throwable $e) {
            Log::info('geocode failed', ['reason' => $e->getMessage()]);

            return null;                           // do not cache a network failure
        }

        if (! $response->successful()) {
            return null;
        }

        $row = $response->json('0');
        if (! is_array($row) || ! isset($row['lat'], $row['lon'])) {
            Cache::put($key, [], now()->addDay());   // remember the miss briefly

            return null;
        }

        $point = [round((float) $row['lat'], 6), round((float) $row['lon'], 6)];
        Cache::put($key, $point, now()->addDays(30));

        return $point;
    }
}
