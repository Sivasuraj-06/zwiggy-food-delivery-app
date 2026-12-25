<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function index(Restaurant $restaurant)
    {
        return ReviewResource::collection(
            Review::with('user:id,name')->where('restaurant_id', $restaurant->id)->orderByDesc('id')->paginate(20)
        );
    }

    /** POST /orders/{id}/review : only the customer, only once, only after delivery. */
    public function store(StoreReviewRequest $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            throw ApiException::notFound('NOT_FOUND', 'Order not found.');
        }
        if ($order->status !== OrderStatus::Delivered) {
            throw ApiException::conflict('ORDER_NOT_DELIVERED', 'You can review an order after it is delivered.');
        }

        if ($order->review()->exists()) {
            throw ApiException::conflict('ALREADY_REVIEWED', 'This order has already been reviewed.');
        }

        try {
            $review = DB::transaction(function () use ($request, $order) {
                $review = Review::create([
                    'user_id' => $request->user()->id,
                    'restaurant_id' => $order->restaurant_id,
                    'order_id' => $order->id,
                    'rating' => $request->validated('rating'),
                    'comment' => $request->validated('comment'),
                ]);

                // Lock the restaurant row so concurrent reviews can't compute the average from stale data.
                $restaurant = Restaurant::whereKey($order->restaurant_id)->lockForUpdate()->firstOrFail();
                $agg = Review::where('restaurant_id', $restaurant->id)->selectRaw('COUNT(*) AS c, AVG(rating) AS a')->first();
                $restaurant->update(['avg_rating' => round((float) $agg->a, 2), 'ratings_count' => (int) $agg->c]);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('ALREADY_REVIEWED', 'This order has already been reviewed.');
        }

        return (new ReviewResource($review))->response()->setStatusCode(201);
    }
}
