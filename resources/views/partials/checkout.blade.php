<template x-if="route.name === 'checkout' && user">
    <div>
        <a class="crumb" href="javascript:history.back()">Back</a>
        <h1 class="display h-page" style="margin-bottom:26px">Checkout</h1>

        <template x-if="!loading.checkout && !cart.items.length">
            <div class="empty">
                <h2 class="empty__title">Your bill is empty</h2>
                <p class="muted">Pick a restaurant and add a few dishes, then come back here to pay.</p>
                <a class="btn btn-dark" href="#/">Find something to eat</a>
            </div>
        </template>

        <div class="checkout" x-show="cart.items.length">
            <div>
                <section class="step">
                    <h2 class="step__title">Delivery address</h2>
                    <template x-for="a in addresses" x-bind:key="a.id">
                        <label class="choice">
                            <input type="radio" name="address" x-bind:value="a.id" x-model.number="addressId">
                            <span>
                                <span class="choice__title" x-text="a.label || 'Address'"></span>
                                <span class="choice__body" style="display:block" x-text="[a.line1, a.line2, a.city, a.pincode].filter(Boolean).join(', ')"></span>
                                <span class="choice__body" style="display:block" x-text="'Phone ' + a.phone"></span>
                            </span>
                        </label>
                    </template>
                    <button type="button" class="btn btn-ghost btn-small" x-show="!showAddressForm" x-on:click="showAddressForm = true">Add a new address</button>

                    <form class="addr-form" x-show="showAddressForm" x-on:submit.prevent="saveAddress()" novalidate>
                        <div class="field">
                            <label class="field__label" for="a-label">Name this address</label>
                            <input id="a-label" class="input" type="text" x-model="addressForm.label" placeholder="Home, Work">
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-phone">Phone number</label>
                            <input id="a-phone" class="input" type="tel" inputmode="numeric" maxlength="10" x-model="addressForm.phone" x-bind:class="{ 'input--bad': addressErrors.phone }" placeholder="10 digits">
                            <span class="field__error" x-show="addressErrors.phone" x-text="fieldError(addressErrors, 'phone')"></span>
                        </div>
                        <div class="field field--wide">
                            <label class="field__label" for="a-line1">Street address</label>
                            <input id="a-line1" class="input" type="text" x-model="addressForm.line1" x-bind:class="{ 'input--bad': addressErrors.line1 }">
                            <span class="field__error" x-show="addressErrors.line1" x-text="fieldError(addressErrors, 'line1')"></span>
                        </div>
                        <div class="field field--wide">
                            <label class="field__label" for="a-line2">Flat, floor or landmark <span class="muted">(optional)</span></label>
                            <input id="a-line2" class="input" type="text" x-model="addressForm.line2">
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-city">City</label>
                            <input id="a-city" class="input" type="text" x-model="addressForm.city" x-bind:class="{ 'input--bad': addressErrors.city }">
                            <span class="field__error" x-show="addressErrors.city" x-text="fieldError(addressErrors, 'city')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-pin">PIN code</label>
                            <input id="a-pin" class="input" type="text" inputmode="numeric" maxlength="6" x-model="addressForm.pincode" x-bind:class="{ 'input--bad': addressErrors.pincode }">
                            <span class="field__error" x-show="addressErrors.pincode" x-text="fieldError(addressErrors, 'pincode')"></span>
                        </div>
                        <div class="field field--wide">
                            <span class="field__label">Map location <span class="muted">(optional)</span></span>
                            <div class="uploader">
                                <button type="button" class="btn btn-ghost btn-small" x-on:click="pinAddress()" x-text="addressForm.latitude !== null ? 'Update pinned location' : 'Pin my current location'"></button>
                                <span class="muted small" x-show="addressForm.latitude !== null">Pinned. Your courier will see this spot on the map.</span>
                                <span class="muted small" x-show="addressForm.latitude === null">Stand at the delivery spot so the map is accurate.</span>
                            </div>
                        </div>
                        <div class="field--wide" style="display:flex;gap:10px">
                            <button type="submit" class="btn btn-dark btn-small">Save address</button>
                            <button type="button" class="btn btn-ghost btn-small" x-show="addresses.length" x-on:click="showAddressForm = false">Cancel</button>
                        </div>
                    </form>
                </section>

                <section class="step">
                    <h2 class="step__title">Payment</h2>
                    <label class="choice">
                        <input type="radio" name="pay" value="cod" x-model="payMethod">
                        <span><span class="choice__title">Cash on delivery</span><span class="choice__body" style="display:block">Pay the courier when your order arrives.</span></span>
                    </label>
                    <label class="choice">
                        <input type="radio" name="pay" value="online" x-model="payMethod">
                        <span><span class="choice__title">Pay online</span><span class="choice__body" style="display:block">Your order is confirmed once the payment goes through.</span></span>
                    </label>
                </section>

                <section class="step">
                    <label class="check"><input type="checkbox" x-model="eco"> Use eco-friendly packaging</label>
                </section>

                <p class="alert" role="alert" x-show="checkoutError" x-text="checkoutError"></p>
            </div>

            <aside aria-label="Bill">
                <div x-data="{ mode: 'checkout' }">
                    @include('partials.bill')
                </div>
            </aside>
        </div>
    </div>
</template>
