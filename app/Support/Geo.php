<?php

namespace App\Support;

/** Small, dependency-free geography helpers (works on every database, including SQLite in tests). */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0088;

    /** Great-circle distance between two points, in kilometres (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /**
     * A rectangle that surely contains every point within $radiusKm. Used to let the database throw away far-away rows
     * cheaply before the exact distance is worked out.
     *
     * @return array{0: float, 1: float, 2: float, 3: float} [minLat, maxLat, minLng, maxLng]
     */
    public static function box(float $lat, float $lng, float $radiusKm): array
    {
        $dLat = rad2deg($radiusKm / self::EARTH_RADIUS_KM);
        $cos = max(0.01, cos(deg2rad($lat)));
        $dLng = min(180.0, rad2deg($radiusKm / (self::EARTH_RADIUS_KM * $cos)));

        return [$lat - $dLat, $lat + $dLat, $lng - $dLng, $lng + $dLng];
    }

    /** A rough travel time by scooter in city traffic (about 24 km/h), never less than one minute. */
    public static function minutes(float $km): int
    {
        return max(1, (int) round($km / 0.4));
    }
}
