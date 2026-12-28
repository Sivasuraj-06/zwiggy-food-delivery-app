<template x-if="route.name === 'orders' && user">
    <div>
        <h1 class="display h-page" style="margin-bottom:8px">Your orders</h1>

        <template x-if="loading.orders">
            <div><div class="skeleton"></div><div class="skeleton"></div></div>
        </template>

        <template x-if="!loading.orders && orders.length === 0">
            <div class="empty">
                <h2 class="empty__title">No orders yet</h2>
                <p class="muted">When you place an order it shows up here, with live updates until it arrives.</p>
                <a class="btn btn-dark" href="#/">Find something to eat</a>
            </div>
        </template>

        <ul class="rows rows--single" style="list-style:none;padding:0" x-show="orders.length">
            <template x-for="o in orders" x-bind:key="o.id">
                <li>
                    <a class="row" x-bind:href="'#/orders/' + o.id">
                        <div class="row__logo"><img x-bind:src="restaurantImage(o.restaurant && o.restaurant.id)" alt="" x-show="restaurantImage(o.restaurant && o.restaurant.id)"></div>
                        <div>
                            <h2 class="row__name" x-text="o.restaurant ? o.restaurant.name : 'Order'"></h2>
                            <div class="row__meta">
                                <span x-text="itemSummary(o)"></span>
                                <span x-text="when(o.created_at)"></span>
                                <span class="num" x-text="o.reference"></span>
                            </div>
                        </div>
                        <div class="row__side">
                            <div class="price" x-text="money(o.pricing.total_paise)"></div>
                            <span class="pill" x-bind:class="pillClass(o.status)" x-text="statusLabel(o.status)"></span>
                        </div>
                    </a>
                </li>
            </template>
        </ul>
    </div>
</template>
