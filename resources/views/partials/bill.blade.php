<section class="bill" aria-label="Your bill">
    <div class="bill__paper">
        <h2 class="bill__title">Your bill</h2>
        <p class="bill__from" x-show="cart.items.length" x-text="'From ' + restaurantName(cart.restaurant_id)"></p>

        <template x-if="!cart.items.length">
            <p class="bill__empty">Your bill is empty. Add a dish to start.</p>
        </template>

        <template x-for="it in cart.items" x-bind:key="it.menu_item_id">
            <div class="bill-item">
                <div class="bill-item__row">
                    <span class="bill-line__name" x-text="it.name"></span>
                    <span class="bill-line__dots"></span>
                    <span class="bill-line__amt" x-text="moneyFixed(it.line_total_paise)"></span>
                </div>
                <div class="bill-item__ctl">
                    <div class="stepper" role="group" x-bind:aria-label="'Quantity of ' + it.name">
                        <button type="button" class="stepper__btn" aria-label="Remove one" x-on:click="setQty(it, it.quantity - 1)">&minus;</button>
                        <span class="stepper__qty" x-text="it.quantity"></span>
                        <button type="button" class="stepper__btn" aria-label="Add one" x-on:click="setQty(it, it.quantity + 1)">+</button>
                    </div>
                    <span class="muted small" x-text="money(it.unit_price_paise) + ' each'"></span>
                </div>
            </div>
        </template>

        <template x-if="cart.items.length && cart.pricing">
            <div>
                <hr class="bill__rule">

                <div class="bill-line"><span>Items</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(cart.pricing.subtotal_paise)"></span></div>
                <div class="bill-line bill-line--off" x-show="cart.pricing.discount_paise > 0">
                    <span x-text="'Coupon ' + cart.pricing.coupon_code"></span><span class="bill-line__dots"></span>
                    <span class="bill-line__amt" x-text="'\u2212' + moneyFixed(cart.pricing.discount_paise)"></span>
                </div>
                <div class="bill-line"><span>GST</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(cart.pricing.tax_paise)"></span></div>
                <div class="bill-line"><span>Delivery</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="cart.pricing.delivery_fee_paise ? moneyFixed(cart.pricing.delivery_fee_paise) : 'Free'"></span></div>

                <hr class="bill__rule">
                <div class="bill-line bill-line--total"><span class="bill-line__name">Total</span><span class="bill-line__dots"></span><span class="bill-line__amt" x-text="moneyFixed(cart.pricing.total_paise)"></span></div>

                <hr class="bill__rule">
                <template x-if="!coupon">
                    <form class="coupon" x-on:submit.prevent="applyCoupon()">
                        <label class="sr-only" for="coupon-input">Coupon code</label>
                        <input id="coupon-input" class="coupon__input" type="text" placeholder="Coupon code" autocomplete="off" x-model="couponInput">
                        <button type="submit" class="btn btn-ghost btn-small">Apply</button>
                    </form>
                </template>
                <template x-if="coupon">
                    <p class="bill__note"><span x-text="'Coupon ' + coupon + ' applied.'"></span> <button type="button" class="link-btn" x-on:click="removeCoupon()">Remove</button></p>
                </template>
                <p class="bill__note field__error" x-show="couponError" x-text="couponError" role="alert"></p>

                <div class="bill__cta">
                    <template x-if="mode !== 'checkout'">
                        <a class="btn btn-primary btn-block" href="#/checkout" x-on:click="sheetOpen = false">Go to checkout</a>
                    </template>
                    <template x-if="mode === 'checkout'">
                        <button type="button" class="btn btn-primary btn-block" x-bind:disabled="placing" x-on:click="placeOrder()" x-text="placing ? 'Placing order\u2026' : (payMethod === 'online' ? 'Place order and pay' : 'Place order')"></button>
                    </template>
                </div>
            </div>
        </template>
    </div>
</section>
