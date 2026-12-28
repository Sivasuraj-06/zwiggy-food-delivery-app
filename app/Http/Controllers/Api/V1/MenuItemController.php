<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MenuItemResource;
use App\Models\MenuItem;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MenuItemController extends Controller
{
    /** GET /menu-items/search?q=pizza : dish search across open restaurants (FULLTEXT on MySQL). */
    public function search(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);

        $items = MenuItem::with('restaurant')
            ->search($data['q'])
            ->where('is_available', true)
            ->whereHas('restaurant', fn ($r) => $r->where('is_open', true)->where('approval_status', 'approved'))
            ->orderBy('id')
            ->paginate(20);

        return MenuItemResource::collection($items);
    }

    /**
     * GET /menu-items/{id}/frequently-ordered-with : "people also ordered" via an order_items self-join.
     */
    public function frequentlyOrderedWith(MenuItem $menuItem): JsonResponse
    {
        [$rows] = CatalogCache::remember('also-ordered:'.$menuItem->id, 300, function () use ($menuItem) {
            return DB::select(
                'SELECT mi.id, mi.name, mi.price_paise, COUNT(*) AS times_together
                   FROM order_items a
                   JOIN order_items b ON b.order_id = a.order_id AND b.menu_item_id <> a.menu_item_id
                   JOIN menu_items mi ON mi.id = b.menu_item_id
                  WHERE a.menu_item_id = ? AND mi.is_available = 1 AND mi.deleted_at IS NULL
               GROUP BY mi.id, mi.name, mi.price_paise
               ORDER BY times_together DESC, mi.id
                  LIMIT 5',
                [$menuItem->id]
            );
        });

        return response()->json(['data' => array_map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => $r->name,
            'price_paise' => (int) $r->price_paise,
            'times_together' => (int) $r->times_together,
        ], $rows)]);
    }
}
