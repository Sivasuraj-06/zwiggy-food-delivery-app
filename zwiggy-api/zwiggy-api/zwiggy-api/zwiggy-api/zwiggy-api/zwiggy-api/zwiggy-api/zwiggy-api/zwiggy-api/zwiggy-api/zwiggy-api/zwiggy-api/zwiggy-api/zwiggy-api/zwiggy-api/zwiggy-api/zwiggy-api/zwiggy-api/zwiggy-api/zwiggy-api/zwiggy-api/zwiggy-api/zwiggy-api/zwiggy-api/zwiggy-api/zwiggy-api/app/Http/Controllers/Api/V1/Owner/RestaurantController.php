<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\RestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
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

        $restaurant = $request->user()->restaurants()->create($data);

        return (new RestaurantResource($restaurant))->response()->setStatusCode(201);
    }

    public function update(RestaurantRequest $request, Restaurant $restaurant)
    {
        Gate::authorize('manage', $restaurant);
        $restaurant->update($request->validated());

        return new RestaurantResource($restaurant->refresh());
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
}
