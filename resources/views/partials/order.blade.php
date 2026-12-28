<template x-if="route.name === 'order' && user">
    <div>
        <a class="crumb" href="#/orders">All orders</a>

        <template x-if="loading.order">
            <div><div class="skeleton"></div><div class="skeleton"></div></div>
        </template>

        <template x-if="order">
            <div class="order-layout">
                <div>
                    <h1 class="display h-page" x-text="order.restaurant ? order.restaurant.name : 'Your order'"></h1>
                    <p class="muted" style="margin:8px 0 0">
                        <span class="num" x-text="'Order ' + order.reference"></span>
                        &nbsp;<span class="pill" x-bind:class="pillClass(order.status)" x-text="statusLabel(order.status)"></span>
                    </p>

                    <ol class="tracker" aria-label="Order progress" x-bind:class="{ 'tracker--cancelled': order.status === 'CANCELLED' }" x-show="order.status !== 'PENDING_PAYMENT'">
                        <template x-for="(s, i) in steps" x-bind:key="s.key">
                            <li class="tracker__step" x-bind:class="stepClass(i)" x-bind:aria-current="stepClass(i) === 'tracker__step--now' ? 'step' : null">
                                <span class="tracker__dot">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" x-show="isDone(i)"><path d="M5 12.5l4.5 4.5L19 7"/></svg>
                                </span>
                                <span x-text="s.label"></span>
                            </li>
                        </template>
                    </ol>

                    <p x-show="order.status === 'PLACED' || order.status === 'ACCEPTED' || order.status === 'PREPARING' || order.status === 'OUT_FOR_DELIVERY'">
                        <strong x-text="({ PLACED: 'Waiting for the restaurant to accept your order.', ACCEPTED: 'The restaurant accepted your order.', PREPARING: 'Your food is being cooked.', OUT_FOR_DELIVERY: 'Your courier is on the way.' })[order.status]"></strong>
                        <span class="muted" x-show="etaText" x-text="' Arriving in about ' + etaText + '.'"></span>
                    </p>
                    <p x-show="order.status === 'DELIVERED'"><strong x-text="'Delivered at ' + clock(order.delivered_at) + '.'"></strong></p>
                    <p x-show="order.status === 'CANCELLED'"><strong>This order was cancelled.</strong> <span class="muted" x-show="order.payment_status === 'REFUNDED' || order.payment_status === 'REFUND_PENDING'">Your payment is being refunded.</span></p>

                    <div class="callout" x-show="order.status === 'OUT_FOR_DELIVERY' && tracking">
                        <p class="callout__title">Your courier is on the way</p>
                        <p class="callout__away" x-show="courierAwayText" x-text="courierAwayText"></p>
                        <p class="muted small" style="margin:0" x-show="tracking" x-text="'Last location update at ' + clock(tracking && tracking.at)"></p>
                    </div>

                    <div class="mapcard" x-show="orderMapPoints" x-cloak>
                        <div id="order-map" class="mapcard__map" role="img" aria-label="Map showing the restaurant, your address and your courier"></div>
                        <ul class="mapcard__key">
                            <li><span class="dot dot--shop"></span>Restaurant</li>
                            <li><span class="dot dot--home"></span>Your address</li>
                            <li x-show="orderMapPoints && orderMapPoints.courier"><span class="dot dot--bike"></span>Courier</li>
                        </ul>
                    </div>

                    <template x-if="order.status === 'PENDING_PAYMENT' && order.payment_method === 'online'">
                        <div class="callout">
                            <p class="callout__title" x-text="'Pay ' + money(order.pricing.total_paise) + ' to confirm this order'"></p>
                            <p class="muted small" style="margin:0">We hold your dishes for a few minutes. Unpaid orders are cancelled automatically.</p>

                            <template x-if="payInfo && payInfo.checkout.provider === 'razorpay'">
                                <button type="button" class="btn btn-primary" style="margin-top:14px" x-on:click="payNow()">Pay now</button>
                            </template>
                            <template x-if="!payInfo && !payLoading">
                                <div>
                                    <p class="small" style="margin:12px 0 0">We couldn&rsquo;t reach the payment provider.</p>
                                    <button type="button" class="btn btn-primary btn-small" style="margin-top:10px" x-on:click="loadPayInfo()">Try again</button>
                                </div>
                            </template>
                            <template x-if="payInfo && payInfo.checkout.provider !== 'razorpay'">
                                <p class="small" style="margin:12px 0 0">Online payment isn&rsquo;t available right now. Cancel this order and choose cash on delivery.</p>
                            </template>
                        </div>
                    </template>

                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin:18px 0">
                        <button type="button" class="btn btn-danger btn-small" x-show="canCancel" x-bind:disabled="cancelling" x-on:click="askCancel()" x-text="cancelling ? 'Cancelling\u2026' : 'Cancel order'"></button>
                        <button type="button" class="btn btn-ghost btn-small" x-show="order.status === 'DELIVERED'" x-on:click="openInvoice()">View invoice</button>
                    </div>

                    <template x-if="order.status === 'DELIVERED' && !reviewDone">
                        <form class="callout" x-on:submit.prevent="submitReview()">
                            <p class="callout__title">How was it?</p>
                            <div class="stars" role="radiogroup" aria-label="Rating">
                                <template x-for="n in 5" x-bind:key="n">
                                    <button type="button" class="star" role="radio" x-bind:aria-checked="reviewRating === n" x-bind:aria-label="n + (n === 1 ? ' star' : ' stars')" x-bind:class="{ 'star--on': reviewRating >= n }" x-on:click="reviewRating = n">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l3 6.9 7.5.7-5.7 5 1.7 7.4L12 18l-6.5 4 1.7-7.4-5.7-5 7.5-.7z"/></svg>
                                    </button>
                                </template>
                            </div>
                            <div class="field" style="margin-top:10px">
                                <label class="field__label" for="review-comment">Comment <span class="muted">(optional)</span></label>
                                <textarea id="review-comment" class="input" rows="3" style="height:auto;padding:10px 14px" maxlength="1000" x-model="reviewComment"></textarea>
                            </div>
                            <p class="field__error" x-show="reviewError" x-text="reviewError" role="alert"></p>
                            <button type="submit" class="btn btn-dark btn-small" style="margin-top:12px">Send review</button>
                        </form>
                    </template>
                    <p x-show="reviewDone"><strong>Thanks for your review.</strong></p>

                    <h2 class="display h-section" style="margin-top:30px">Order history</h2>
                    <ul class="history">
                        <template x-for="(h, i) in (order.history || [])" x-bind:key="i">
                            <li class="history__item">
                                <span class="history__time" x-text="when(h.at)"></span>
                                <span><strong x-text="statusLabel(h.to)"></strong> <span class="muted" x-show="h.note" x-text="h.note"></span></span>
                            </li>
                        </template>
                    </ul>
                </div>

                <aside aria-label="Order receipt">
                    <section class="bill">
                        <div class="bill__paper">
                            <h2 class="bill__title" x-text="'Order ' + order.reference"></h2>
                            <p class="bill__from" x-text="'From ' + (order.restaurant ? order.restaurant.name : '')"></p>
                            <template x-for="(it, i) in order.items" x-bind:key="i">
                                <div class="bill-line">
                                    <span class="bill-line__name" x-text="it.quantity + ' \u00D7 ' + it.name"></span>
                                    <span class="bill-line__dots"></span>
                                    <span class="bill-line__amt" x-text="moneyFixed(it.line_total_paise)"></span>
                                </div>
                            </template>
                            <hr class="bill__rule">
                            <div class="bill-line"><span>Items</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(order.pricing.subtotal_paise)"></span></div>
                            <div class="bill-line bill-line--off" x-show="order.pricing.discount_paise > 0"><span x-text="'Coupon ' + order.pricing.coupon_code"></span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="'\u2212' + moneyFixed(order.pricing.discount_paise)"></span></div>
                            <div class="bill-line"><span>GST</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(order.pricing.tax_paise)"></span></div>
                            <div class="bill-line"><span>Delivery</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="order.pricing.delivery_fee_paise ? moneyFixed(order.pricing.delivery_fee_paise) : 'Free'"></span></div>
                            <hr class="bill__rule">
                            <div class="bill-line bill-line--total"><span class="bill-line__name">Total</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(order.pricing.total_paise)"></span></div>
                            <hr class="bill__rule">
                            <p class="small" style="margin:0"><strong x-text="order.payment_method === 'cod' ? 'Cash on delivery' : 'Paid online'"></strong>
                                <span class="muted" x-text="order.payment_status === 'PAID' ? ' (paid)' : ''"></span></p>
                            <p class="small muted" style="margin:6px 0 0" x-text="'Delivering to ' + [order.delivery.line1, order.delivery.city, order.delivery.pincode].filter(Boolean).join(', ')"></p>
                        </div>
                    </section>
                </aside>
            </div>
        </template>
    </div>
</template>
