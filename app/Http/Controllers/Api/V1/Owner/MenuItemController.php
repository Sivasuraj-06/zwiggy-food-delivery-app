<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\MenuItemRequest;
use App\Http\Resources\MenuItemResource;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Services\ImageStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MenuItemController extends Controller
{
    public function index(Restaurant $restaurant)
    {
        Gate::authorize('manage', $restaurant);

        return MenuItemResource::collection($restaurant->menuItems()->orderBy('category')->orderBy('id')->get());
    }

    public function store(MenuItemRequest $request, Restaurant $restaurant)
    {
        Gate::authorize('manage', $restaurant);

        $item = $restaurant->menuItems()->create($request->validated());

        return (new MenuItemResource($item))->response()->setStatusCode(201);
    }

    public function update(MenuItemRequest $request, MenuItem $menuItem)
    {
        Gate::authorize('manage', $menuItem->restaurant);
        $menuItem->update($request->validated());

        return new MenuItemResource($menuItem->refresh());
    }

    public function uploadImage(Request $request, MenuItem $menuItem, ImageStore $images)
    {
        Gate::authorize('manage', $menuItem->restaurant);
        $request->validate(['image' => ImageStore::RULES]);

        $old = $menuItem->image;
        $menuItem->update(['image' => $images->store($request->file('image'), 'dishes', 1200, ImageStore::RATIO_DISH)]);
        $images->delete($old);

        return new MenuItemResource($menuItem->refresh());
    }

    public function removeImage(MenuItem $menuItem, ImageStore $images)
    {
        Gate::authorize('manage', $menuItem->restaurant);
        $images->delete($menuItem->image);
        $menuItem->update(['image' => null]);

        return new MenuItemResource($menuItem->refresh());
    }

    public function destroy(MenuItem $menuItem): Response
    {
        Gate::authorize('manage', $menuItem->restaurant);
        $menuItem->delete();

        return response()->noContent();
    }
}
