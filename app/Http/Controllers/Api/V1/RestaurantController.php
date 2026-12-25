<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\Support\CatalogCache;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestaurantController extends Controller
{
    /**
     * GET /restaurants?q=&cuisine=&open=&min_rating=&sort=rating|name|newest|distance&lat=&lng=&radius_km=&per_page=&page=
     * With lat and lng every row carries distance_km; sort=distance lists the nearest first and radius_km hides the far ones.
     * Result pages are cached (version-stamped; any catalog write invalidates). X-Cache: HIT|MISS shows it.
     */
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'cuisine' => ['nullable', 'string', 'max:60'],
            'open' => ['nullable', 'boolean'],
            'min_rating' => ['nullable', 'numeric', 'between:0,5'],
            'sort' => ['nullable', 'in:rating,name,newest,distance'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng,radius_km', 'required_if:sort,distance'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat,radius_km', 'required_if:sort,distance'],
            'radius_km' => ['nullable', 'numeric', 'between:0.5,100'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($params['per_page'] ?? 12);
        if (isset($params['lat'], $params['lng'])) {
            // About 100 m of precision keeps the cache useful: people standing near each other share a result.
            $params['lat'] = round((float) $params['lat'], 3);
            $params['lng'] = round((float) $params['lng'], 3);
        } else {
            unset($params['lat'], $params['lng'], $params['radius_km']);
        }
        $key = 'restaurants:'.md5(json_encode($params));

        [$payload, $hit] = CatalogCache::remember($key, (int) config('zwiggy.catalog_cache_ttl'), function () use ($params, $perPage) {
            $query = Restaurant::query()
                ->approved()
                ->when($params['q'] ?? null, fn ($q, $term) => $q->search($term))
                ->when($params['cuisine'] ?? null, fn ($q, $c) => $q->where('cuisine', $c))
                ->when(array_key_exists('open', $params), fn ($q) => $q->where('is_open', filter_var($params['open'], FILTER_VALIDATE_BOOLEAN)))
                ->when($params['min_rating'] ?? null, fn ($q, $r) => $q->where('avg_rating', '>=', $r));

            match ($params['sort'] ?? 'rating') {
                'name' => $query->orderBy('name'),
                'newest' => $query->orderByDesc('id'),
                default => $query->orderByDesc('avg_rating')->orderBy('id'),
            };

            $distances = [];
            if (isset($params['lat'], $params['lng'])) {
                [$items, $total, $distances] = $this->nearby($query, $params, $perPage);
                $page = new \Illuminate\Pagination\LengthAwarePaginator($items, $total, $perPage, (int) ($params['page'] ?? 1));
            } else {
                $page = $query->paginate($perPage);
            }

            // Up to three dish photos per restaurant, fetched in one query, so list cards can show real food.
            $previews = \App\Models\MenuItem::whereIn('restaurant_id', $page->getCollection()->pluck('id'))
                ->where('is_available', true)->whereNotNull('image')->orderBy('id')
                ->get(['restaurant_id', 'image'])->groupBy('restaurant_id');

            $rows = array_map(
                fn (array $r) => $r + ['previews' => ($previews[$r['id']] ?? collect())->pluck('image')->take(3)->values()->all()]
                    + (isset($params['lat']) ? ['distance_km' => $distances[$r['id']] ?? null] : []),
                json_decode(json_encode(RestaurantResource::collection($page->getCollection())), true),
            );

            return [
                'data' => $rows,
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ];
        });

        return response()->json($payload)->header('X-Cache', $hit ? 'HIT' : 'MISS');
    }

    /**
     * Distance-aware listing. The database only narrows by a bounding box; exact distances, ordering and paging are done
     * here so it behaves the same on MySQL, SQLite and everything else.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: int, 2: array<int, float|null>}
     */
    private function nearby($query, array $params, int $perPage): array
    {
        $lat = (float) $params['lat'];
        $lng = (float) $params['lng'];
        $radius = isset($params['radius_km']) ? (float) $params['radius_km'] : null;

        if ($radius !== null) {
            [$minLat, $maxLat, $minLng, $maxLng] = Geo::box($lat, $lng, $radius);
            $query->whereBetween('latitude', [$minLat, $maxLat])->whereBetween('longitude', [$minLng, $maxLng]);
        }

        $all = $query->get();
        $km = [];
        foreach ($all as $r) {
            $km[$r->id] = ($r->latitude !== null && $r->longitude !== null) ? round(Geo::km($lat, $lng, $r->latitude, $r->longitude), 1) : null;
        }
        if ($radius !== null) {
            $all = $all->filter(fn ($r) => $km[$r->id] !== null && $km[$r->id] <= $radius);
        }

        $far = PHP_FLOAT_MAX;
        $sorted = match ($params['sort'] ?? 'rating') {
            'distance' => $all->sortBy(fn ($r) => [$km[$r->id] ?? $far, $r->id]),
            'name' => $all->sortBy(fn ($r) => mb_strtolower($r->name)),
            'newest' => $all->sortByDesc('id'),
            default => $all->sortBy(fn ($r) => [-1 * (float) $r->avg_rating, $r->id]),
        };

        $pageNo = max(1, (int) ($params['page'] ?? 1));

        return [$sorted->values()->slice(($pageNo - 1) * $perPage, $perPage)->values(), $sorted->count(), $km];
    }

    public function show(Restaurant $restaurant): JsonResponse
    {
        if ($restaurant->approval_status !== 'approved') {
            throw \App\Exceptions\ApiException::notFound('NOT_FOUND', 'Resource not found.');
        }

        $build = function () use ($restaurant) {
            $restaurant->load(['menuItems' => fn ($q) => $q->where('is_available', true)->orderBy('category')->orderBy('id')]);

            // Plain arrays, not resource objects: the menu is a nested resource, and a cached object graph comes back empty from a real
            // (serialising) cache store such as file or Redis, which is exactly what hid every dish on the second page view.
            return ['data' => json_decode(json_encode(new RestaurantResource($restaurant)), true)];
        };

        [$payload, $hit] = CatalogCache::remember('restaurant:'.$restaurant->id, (int) config('zwiggy.catalog_cache_ttl'), $build);

        // A page with no dishes is never trusted from the cache and never kept in it. If a cached copy is empty, build the
        // page again from the database. Only if that is empty too is the menu really empty, and that is logged with the counts.
        if (empty($payload['data']['menu'])) {
            CatalogCache::forget('restaurant:'.$restaurant->id);
            if ($hit) {
                $payload = $build();
                $hit = false;
                if (! empty($payload['data']['menu'])) {
                    CatalogCache::put('restaurant:'.$restaurant->id, (int) config('zwiggy.catalog_cache_ttl'), $payload);
                }
            }

            if (empty($payload['data']['menu'])) {
                CatalogCache::forget('restaurant:'.$restaurant->id);
                \Illuminate\Support\Facades\Log::warning('restaurant.empty_menu', [
                    'restaurant_id' => $restaurant->id,
                    'slug' => $restaurant->slug,
                    'items_total' => \App\Models\MenuItem::withTrashed()->where('restaurant_id', $restaurant->id)->count(),
                    'items_available' => \App\Models\MenuItem::where('restaurant_id', $restaurant->id)->where('is_available', true)->count(),
                    'cache_hit' => $hit,
                ]);
            }
        }

        return response()->json($payload)->header('X-Cache', $hit ? 'HIT' : 'MISS');
    }
}
