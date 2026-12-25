<?php

use App\Http\Controllers\Api\V1\Admin\AnalyticsController;
use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MenuItemController;
use App\Http\Controllers\Api\V1\MetricsController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\Owner\MenuItemController as OwnerMenuItemController;
use App\Http\Controllers\Api\V1\Owner\RestaurantController as OwnerRestaurantController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\RestaurantController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\TrackingController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---- Operations: readiness probe and Prometheus scrape (token-protected in production) ----
    Route::get('health', HealthController::class)->name('health');
    Route::get('metrics', MetricsController::class)->name('metrics');

    // ---- Payment provider callbacks (HMAC-authenticated, no bearer token) ----
    Route::post('webhooks/payments', [WebhookController::class, 'handle'])
        ->middleware('throttle:webhooks')
        ->name('webhooks.payments');

    // ---- Auth ----
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login', [AuthController::class, 'login']);
            Route::post('refresh', [AuthController::class, 'refresh']);
            Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
            Route::post('reset-password', [AuthController::class, 'resetPassword']);
        });

        Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:auth'])
            ->name('verification.verify');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::patch('profile', [AuthController::class, 'updateProfile']);
            Route::put('password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');
            Route::post('logout', [AuthController::class, 'logout']);
            Route::post('email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1');
        });
    });

    // ---- Partner applications (pending until an admin approves) ----
    Route::middleware('throttle:auth')->prefix('partners')->group(function () {
        Route::post('restaurants', [\App\Http\Controllers\Api\V1\Partner\ApplicationController::class, 'restaurant']);
        Route::post('couriers', [\App\Http\Controllers\Api\V1\Partner\ApplicationController::class, 'courier']);
    });

    // ---- Public catalog (cached, searchable, paginated) ----
    Route::middleware('throttle:api')->group(function () {
        Route::get('restaurants', [RestaurantController::class, 'index']);
        Route::get('restaurants/{restaurant:slug}', [RestaurantController::class, 'show']);
        Route::get('restaurants/{restaurant:slug}/reviews', [ReviewController::class, 'index']);
        Route::get('menu-items/search', [MenuItemController::class, 'search']);
        Route::get('menu-items/{menuItem}/frequently-ordered-with', [MenuItemController::class, 'frequentlyOrderedWith']);
    });

    // ---- Authenticated ----
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

        // Customer: address book, cart, checkout, payment, reviews
        Route::middleware('role:customer')->group(function () {
            Route::post('addresses/{address}/default', [AddressController::class, 'makeDefault']);
            Route::apiResource('addresses', AddressController::class)->except('show');

            Route::middleware('verified.api')->group(function () {
                Route::get('cart', [CartController::class, 'show']);
                Route::put('cart/items', [CartController::class, 'setItem']);
                Route::delete('cart', [CartController::class, 'destroy']);

                Route::get('orders', [OrderController::class, 'index']);
                Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:orders');

                Route::post('orders/{order}/payment', [PaymentController::class, 'initiate']);
                Route::post('orders/{order}/payment/verify', [PaymentController::class, 'verify']);
                Route::post('orders/{order}/review', [ReviewController::class, 'store']);
            });
        });

        // Any authenticated role: access to a specific order is decided by OrderPolicy
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::get('orders/{order}/invoice', [OrderController::class, 'invoice']);
        Route::get('orders/{order}/tracking', [TrackingController::class, 'show']);
        Route::get('orders/{order}/stream', [TrackingController::class, 'stream']);
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])
            ->middleware('role:owner,delivery,admin');

        // Restaurant owners (and admins)
        Route::prefix('owner')->middleware('role:owner,admin')->group(function () {
            Route::get('orders', [OrderController::class, 'queue']);
            Route::get('restaurants', [OwnerRestaurantController::class, 'index']);
            Route::post('restaurants', [OwnerRestaurantController::class, 'store']);
            Route::put('restaurants/{restaurant}', [OwnerRestaurantController::class, 'update']);
            Route::delete('restaurants/{restaurant}', [OwnerRestaurantController::class, 'destroy']);
            Route::get('restaurants/{restaurant}/menu-items', [OwnerMenuItemController::class, 'index']);
            Route::post('restaurants/{restaurant}/menu-items', [OwnerMenuItemController::class, 'store']);
            Route::put('menu-items/{menuItem}', [OwnerMenuItemController::class, 'update']);
            Route::post('menu-items/{menuItem}/image', [OwnerMenuItemController::class, 'uploadImage'])->middleware('throttle:30,1');
            Route::delete('menu-items/{menuItem}/image', [OwnerMenuItemController::class, 'removeImage']);
            Route::post('restaurants/{restaurant}/images/{kind}', [OwnerRestaurantController::class, 'uploadImage'])->whereIn('kind', ['logo', 'cover'])->middleware('throttle:30,1');
            Route::delete('restaurants/{restaurant}/images/{kind}', [OwnerRestaurantController::class, 'removeImage'])->whereIn('kind', ['logo', 'cover']);
            Route::delete('menu-items/{menuItem}', [OwnerMenuItemController::class, 'destroy']);
        });

        // Couriers
        Route::prefix('delivery')->middleware('role:delivery,admin')->group(function () {
            Route::get('available', [OrderController::class, 'available']);
            Route::get('orders', [OrderController::class, 'mine']);
            Route::post('orders/{order}/location', [TrackingController::class, 'store']);
        });

        // Admin
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('analytics/summary', [AnalyticsController::class, 'summary']);
            Route::get('analytics/revenue-daily', [AnalyticsController::class, 'revenueDaily']);
            Route::get('export/orders.csv', [AnalyticsController::class, 'exportOrders']);
            Route::get('staff', \App\Http\Controllers\Api\V1\Admin\StaffController::class);
            Route::get('applications', [\App\Http\Controllers\Api\V1\Admin\ApplicationReviewController::class, 'index']);
            Route::post('applications/restaurants/{restaurant}/approve', [\App\Http\Controllers\Api\V1\Admin\ApplicationReviewController::class, 'approveRestaurant']);
            Route::post('applications/restaurants/{restaurant}/reject', [\App\Http\Controllers\Api\V1\Admin\ApplicationReviewController::class, 'rejectRestaurant']);
            Route::post('applications/couriers/{user}/approve', [\App\Http\Controllers\Api\V1\Admin\ApplicationReviewController::class, 'approveCourier']);
            Route::post('applications/couriers/{user}/reject', [\App\Http\Controllers\Api\V1\Admin\ApplicationReviewController::class, 'rejectCourier']);
        });
    });
});
