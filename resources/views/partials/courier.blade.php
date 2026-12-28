<template x-if="route.name === 'deliveries' && user && isCourier">
    <div>
        <div class="dash-head">
            <h1 class="display h-page">Deliveries</h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="btn btn-small btn-ghost" x-show="carrying.length" x-on:click="simulateRide()" x-text="courier.simulating ? 'Stop demo ride' : 'Demo: simulate the ride'"></button>
                <button type="button" class="btn btn-small" x-bind:class="courier.sharing ? 'btn-dark' : 'btn-ghost'" x-on:click="toggleSharing()" x-text="courier.sharing ? 'Sharing my location' : 'Share my location'"></button>
            </div>
        </div>

        <template x-if="courier.loading"><div><div class="skeleton"></div><div class="skeleton"></div></div></template>

        <template x-if="!courier.loading">
            <div>
                <h2 class="display h-section">Carrying now</h2>
                <template x-if="carrying.length === 0"><p class="muted">You aren&rsquo;t carrying an order. Pick one up from the list below.</p></template>
                <div class="jobs">
                    <template x-for="o in carrying" x-bind:key="o.id">
                        <article class="job">
                            <header class="job__head">
                                <strong class="num" x-text="o.reference"></strong>
                                <span class="muted small" x-text="'From ' + (o.restaurant ? o.restaurant.name : '')"></span>
                            </header>
                            <p class="job__addr" x-text="[o.delivery.line1, o.delivery.line2, o.delivery.city, o.delivery.pincode].filter(Boolean).join(', ')"></p>
                            <p class="job__meta">
                                <a class="link" x-bind:href="'tel:' + o.delivery.phone" x-show="o.delivery.phone" x-text="'Call ' + o.delivery.phone"></a>
                                <strong x-show="o.payment_method === 'cod'" x-text="'Collect ' + money(o.pricing.total_paise) + ' in cash'"></strong>
                                <span class="muted" x-show="o.payment_method !== 'cod'">Already paid online</span>
                            </p>
                            <div class="job__actions">
                                <button type="button" class="btn btn-primary" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'DELIVERED')" x-text="o.payment_method === 'cod' ? 'Cash collected, mark delivered' : 'Mark delivered'"></button>
                            </div>
                        </article>
                    </template>
                </div>

                <h2 class="display h-section" style="margin-top:34px">Ready for pickup</h2>
                <template x-if="courier.available.length === 0"><p class="muted">No orders are waiting. This list refreshes by itself.</p></template>
                <div class="jobs">
                    <template x-for="o in courier.available" x-bind:key="o.id">
                        <article class="job">
                            <header class="job__head">
                                <strong class="num" x-text="o.reference"></strong>
                                <span class="muted small" x-text="'At ' + (o.restaurant ? o.restaurant.name : '')"></span>
                            </header>
                            <p class="job__addr" x-text="'Deliver to ' + [o.delivery.line1, o.delivery.city, o.delivery.pincode].filter(Boolean).join(', ')"></p>
                            <p class="job__meta"><span class="muted" x-text="itemSummary(o)"></span></p>
                            <div class="job__actions">
                                <button type="button" class="btn btn-primary" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'OUT_FOR_DELIVERY')">Pick up</button>
                            </div>
                        </article>
                    </template>
                </div>

                <template x-if="dropped.length">
                    <div>
                        <h2 class="display h-section" style="margin-top:34px">Delivered in the last day</h2>
                        <ul class="history">
                            <template x-for="o in dropped" x-bind:key="o.id">
                                <li class="history__item"><span class="history__time" x-text="when(o.delivered_at)"></span><span><strong x-text="o.reference"></strong> <span class="muted" x-text="money(o.pricing.total_paise)"></span></span></li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </template>
    </div>
</template>
