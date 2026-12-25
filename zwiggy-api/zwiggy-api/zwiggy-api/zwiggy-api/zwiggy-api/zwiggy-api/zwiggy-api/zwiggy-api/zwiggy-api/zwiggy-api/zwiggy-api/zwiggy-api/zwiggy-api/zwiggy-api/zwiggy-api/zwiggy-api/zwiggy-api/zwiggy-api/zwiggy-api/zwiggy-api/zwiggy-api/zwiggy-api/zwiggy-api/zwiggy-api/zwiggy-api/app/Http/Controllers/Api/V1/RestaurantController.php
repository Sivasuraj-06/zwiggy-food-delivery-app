<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestaurantController extends Controller
{
    /**
     * GET /restaurants?q=&cuisine=&open=&min_rating=&sort=rating|name|newest&per_page=&page=
     * Result pages are cached (version-stamped; any catalog write invalidates). X-Cache: HIT|MISS shows it.
     */
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'cuisine' => ['nullable', 'string', 'max:60'],
            'open' => ['nullable', 'boolean'],
            'min_rating' => ['nullable', 'numeric', 'between:0,5'],
            'sort' => ['nullable', 'in:rating,name,newest'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($params['per_page'] ?? 12);
        $key = 'restaurants:'.md5(json_encode($params));

        [$payload, $hit] = CatalogCache::remember($key, (int) config('zwiggy.catalog_cache_ttl'), function () use ($params, $perPage) {
            $query = Restaurant::query()
                ->when($params['q'] ?? null, fn ($q, $term) => $q->search($term))
                ->when($params['cuisine'] ?? null, fn ($q, $c) => $q->where('cuisine', $c))
                ->when(array_key_exists('open', $params), fn ($q) => $q->where('is_open', filter_var($params['open'], FILTER_VALIDATE_BOOLEAN)))
                ->when($params['min_rating'] ?? null, fn ($q, $r) => $q->where('avg_rating', '>=', $r));

            match ($params['sort'] ?? 'rating') {
                'name' => $query->orderBy('name'),
                'newest' => $query->orderByDesc('id'),
                default => $query->orderByDesc('avg_rating')->orderBy('id'),
            };

            $page = $query->paginate($perPage);

            return [
                'data' => RestaurantResource::collection($page->getCollection())->resolve(),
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

    public function show(Restaurant $restaurant): JsonResponse
    {
        [$payload, $hit] = CatalogCache::remember('restaurant:'.$restaurant->id, (int) config('zwiggy.catalog_cache_ttl'), function () use ($restaurant) {
            $restaurant->load(['menuItems' => fn ($q) => $q->where('is_available', true)->orderBy('category')->orderBy('id')]);

            return ['data' => (new RestaurantResource($restaurant))->resolve()];
        });

        return response()->json($payload)->header('X-Cache', $hit ? 'HIT' : 'MISS');
    }
}
