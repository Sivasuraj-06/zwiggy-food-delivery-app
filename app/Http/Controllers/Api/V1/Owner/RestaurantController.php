<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\RestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\Services\ImageStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class RestaurantController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $restaurants = Restaurant::query()
            ->when(! $user->hasRole(Role::Admin), fn ($q) => $q->where('owner_id', $user->id))
            ->orderBy('id')
            ->get();

        return RestaurantResource::collection($restaurants);
    }

    public function store(RestaurantRequest $request)
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data = $this->withPoint($data);

        $restaurant = new Restaurant($data);
        $restaurant->owner_id = $request->user()->id;
        // A restaurant an owner adds later also waits for an admin (admins' own additions go live at once).
        $isAdmin = $request->user()->hasRole(Role::Admin);
        $restaurant->approval_status = $isAdmin ? 'approved' : 'pending';
        $restaurant->is_open = $isAdmin ? ($data['is_open'] ?? true) : false;
        $restaurant->save();

        return (new RestaurantResource($restaurant))->response()->setStatusCode(201);
    }

    public function update(RestaurantRequest $request, Restaurant $restaurant)
    {
        Gate::authorize('manage', $restaurant);

        if ($restaurant->approval_status !== 'approved' && $request->boolean('is_open')) {
            throw \App\Exceptions\ApiException::conflict('NOT_APPROVED', 'This restaurant can open for orders once an admin approves it.');
        }

        $data = $request->validated();
        // Moving the address without giving a new pin re-places the restaurant on the map.
        if (isset($data['address']) && $data['address'] !== $restaurant->address && ! isset($data['latitude'], $data['longitude'])) {
            $data = $this->withPoint($data);
        }
        $restaurant->update($data);

        return new RestaurantResource($restaurant->refresh());
    }

    /** POST /owner/restaurants/{id}/images/{logo|cover} */
    public function uploadImage(Request $request, Restaurant $restaurant, string $kind, ImageStore $images)
    {
        Gate::authorize('manage', $restaurant);
        $column = $this->imageColumn($kind);
        $request->validate(['image' => ImageStore::RULES]);

        $old = $restaurant->{$column};
        $restaurant->update([$column => $images->store($request->file('image'), 'restaurants', $kind === 'logo' ? 500 : 1500, $kind === 'logo' ? ImageStore::RATIO_LOGO : ImageStore::RATIO_COVER)]);
        $images->delete($old);

        return new RestaurantResource($restaurant->refresh());
    }

    public function removeImage(Restaurant $restaurant, string $kind, ImageStore $images)
    {
        Gate::authorize('manage', $restaurant);
        $column = $this->imageColumn($kind);
        $images->delete($restaurant->{$column});
        $restaurant->update([$column => null]);

        return new RestaurantResource($restaurant->refresh());
    }

    private function imageColumn(string $kind): string
    {
        return match ($kind) {
            'logo' => 'logo',
            'cover' => 'image',
            default => throw \App\Exceptions\ApiException::notFound('NOT_FOUND', 'Resource not found.'),
        };
    }

    public function destroy(Restaurant $restaurant): Response
    {
        Gate::authorize('manage', $restaurant);
        $restaurant->delete();   // soft delete: order history keeps its references

        return response()->noContent();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'restaurant';
        $slug = $base;

        while (Restaurant::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function withPoint(array $data): array
    {
        if (isset($data['latitude'], $data['longitude']) || empty($data['address'])) {
            return $data;
        }

        $point = app(\App\Services\Geocoder::class)->locate([$data['address']]);
        if ($point) {
            [$data['latitude'], $data['longitude']] = $point;
        }

        return $data;
    }
}
