{{-- Partner sign-up: restaurants and delivery partners apply here and wait for an admin to approve them. --}}
<template x-if="route.name === 'apply'">
    <div class="auth-split auth-split--partner">
        <aside class="auth-art" aria-hidden="true">
            <div class="plates auth-art__plates">
                <div class="plate plate--a"><img src="/img/food/bowl.svg" alt=""></div>
                <div class="plate plate--b"><img src="/img/food/sushi.svg" alt=""></div>
                <div class="plate plate--c"><img src="/img/food/noodles.svg" alt=""></div>
            </div>
            <p class="auth-art__line" x-text="route.params.kind === 'restaurant' ? 'Put your kitchen in front of hungry people.' : 'Earn by delivering food near you.'"></p>
            <ul class="auth-art__list">
                <li>Apply in two minutes</li>
                <li>We review every application</li>
                <li>You get an email the moment you are approved</li>
            </ul>
        </aside>

        <div class="auth-card">
            <template x-if="applied">
                <div>
                    <h1 class="display h-page">Application received</h1>
                    <p class="muted">We will review it and email <strong x-text="applied.email"></strong> once a decision is made. Check your inbox for a link to confirm your email address too.</p>
                    <p class="auth__alt"><a x-bind:href="applied.kind === 'restaurant' ? '#/restaurant/login' : '#/delivery/login'">Go to login</a></p>
                </div>
            </template>

            <template x-if="!applied">
                <div>
                    <h1 class="display h-page" x-text="route.params.kind === 'restaurant' ? 'List your restaurant' : 'Deliver with Zwiggy'"></h1>
                    <p class="muted" x-text="route.params.kind === 'restaurant' ? 'Tell us about you and your restaurant. You can log in after an admin approves the application.' : 'Tell us about you and how you will travel. You can log in after an admin approves the application.'"></p>
                    <form class="form" style="margin-top:22px" x-on:submit.prevent="submitApplication()" novalidate>
                        <p class="alert" role="alert" x-show="formError" x-text="formError"></p>

                        <template x-if="route.params.kind === 'restaurant'">
                            <div class="form">
                                <div class="field">
                                    <label class="field__label" for="a-rname">Restaurant name</label>
                                    <input id="a-rname" class="input" type="text" maxlength="120" required x-model="form.restaurant_name" x-bind:class="{ 'input--bad': formErrors.restaurant_name }">
                                    <span class="field__error" x-show="formErrors.restaurant_name" x-text="fieldError(formErrors, 'restaurant_name')"></span>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="a-cuisine">Cuisine</label>
                                    <input id="a-cuisine" class="input" type="text" maxlength="60" placeholder="South Indian, Italian, Chinese" required x-model="form.cuisine" x-bind:class="{ 'input--bad': formErrors.cuisine }">
                                    <span class="field__error" x-show="formErrors.cuisine" x-text="fieldError(formErrors, 'cuisine')"></span>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="a-addr">Restaurant address</label>
                                    <input id="a-addr" class="input" type="text" maxlength="255" autocomplete="street-address" required x-model="form.address" x-bind:class="{ 'input--bad': formErrors.address }">
                                    <span class="field__error" x-show="formErrors.address" x-text="fieldError(formErrors, 'address')"></span>
                                    <span class="field__hint">Include the area and PIN code. We place your restaurant on the map from this address, so customers nearby find you.</span>
                                    <div class="uploader">
                                        <button type="button" class="btn btn-ghost btn-small" x-on:click="pinRestaurant()" x-text="form.latitude !== null ? 'Update pinned location' : 'Pin where I am now'"></button>
                                        <span class="muted small" x-show="form.latitude !== null">Pinned. This overrides the address lookup.</span>
                                        <span class="muted small" x-show="form.latitude === null">Optional. Use it only if you are at the restaurant right now.</span>
                                    </div>
                                </div>
                                <div class="field">
                                    <span class="field__label">Restaurant logo <span class="muted">(optional)</span></span>
                                    <div class="uploader">
                                        <div class="uploader__thumb"><img x-show="form.logoPreview" x-bind:src="form.logoPreview" alt="Logo preview"><span x-show="!form.logoPreview" class="muted small">No logo</span></div>
                                        <label class="btn btn-ghost btn-small uploader__btn" for="a-logo">Choose picture</label>
                                        <input id="a-logo" class="sr-only" type="file" accept="image/png,image/jpeg,image/webp" x-on:change="pickLogo($event)">
                                        <span class="field__hint">Square, at least 500 x 500 px. JPG, PNG or WebP, up to 8 MB.</span>
                                    </div>
                                    <span class="field__error" x-show="formErrors.logo" x-text="fieldError(formErrors, 'logo')"></span>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="a-owner">Your name</label>
                                    <input id="a-owner" class="input" type="text" autocomplete="name" required x-model="form.owner_name" x-bind:class="{ 'input--bad': formErrors.owner_name }">
                                    <span class="field__error" x-show="formErrors.owner_name" x-text="fieldError(formErrors, 'owner_name')"></span>
                                </div>
                            </div>
                        </template>

                        <template x-if="route.params.kind === 'delivery'">
                            <div class="form">
                                <div class="field">
                                    <label class="field__label" for="a-name">Full name</label>
                                    <input id="a-name" class="input" type="text" autocomplete="name" required x-model="form.name" x-bind:class="{ 'input--bad': formErrors.name }">
                                    <span class="field__error" x-show="formErrors.name" x-text="fieldError(formErrors, 'name')"></span>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="a-vehicle">Vehicle</label>
                                    <select id="a-vehicle" class="input" x-model="form.vehicle">
                                        <option value="bike">Motorbike</option>
                                        <option value="scooter">Scooter</option>
                                        <option value="bicycle">Bicycle</option>
                                        <option value="car">Car</option>
                                    </select>
                                    <span class="field__error" x-show="formErrors.vehicle" x-text="fieldError(formErrors, 'vehicle')"></span>
                                </div>
                            </div>
                        </template>

                        <div class="field">
                            <label class="field__label" for="a-email">Email</label>
                            <input id="a-email" class="input" type="email" autocomplete="email" required x-model="form.email" x-bind:class="{ 'input--bad': formErrors.email }">
                            <span class="field__error" x-show="formErrors.email" x-text="fieldError(formErrors, 'email')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-phone">Phone</label>
                            <input id="a-phone" class="input" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel-national" required x-model="form.phone" x-bind:class="{ 'input--bad': formErrors.phone }">
                            <span class="field__hint">10 digits, starting with 6 to 9.</span>
                            <span class="field__error" x-show="formErrors.phone" x-text="fieldError(formErrors, 'phone')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-pass">Password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="a-pass" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password" x-bind:class="{ 'input--bad': formErrors.password }">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                            <span class="field__hint">At least 8 characters, with letters and numbers.</span>
                            <span class="field__error" x-show="formErrors.password" x-text="fieldError(formErrors, 'password')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="a-pass2">Confirm password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="a-pass2" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password_confirmation">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="busy" x-text="busy ? 'Sending\u2026' : 'Submit application'"></button>
                    </form>
                    <p class="auth__alt">Already approved? <a x-bind:href="route.params.kind === 'restaurant' ? '#/restaurant/login' : '#/delivery/login'">Log in</a></p>
                </div>
            </template>
        </div>
    </div>
</template>
