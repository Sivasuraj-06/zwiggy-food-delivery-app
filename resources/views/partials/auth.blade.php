{{-- Login, sign up, forgot and reset share one split layout. --}}
<template x-if="['login','register','forgot','reset'].includes(route.name)">
    <div class="auth-split" x-bind:class="{ 'auth-split--partner': route.name === 'login' && portal !== 'customer' }">
        <aside class="auth-art" aria-hidden="true">
            <div class="plates auth-art__plates">
                <div class="plate plate--a"><img src="/img/food/burrito.svg" alt=""></div>
                <div class="plate plate--b"><img src="/img/food/burger.svg" alt=""></div>
                <div class="plate plate--c"><img src="/img/food/sushi.svg" alt=""></div>
            </div>
            <p class="auth-art__line" x-text="route.name === 'register' ? 'Dinner from kitchens around you, at the price on the menu.' : (route.name === 'login' ? portalCopy.line : 'Hot food from the kitchens near you.')"></p>
            <ul class="auth-art__list">
                <template x-for="point in (route.name === 'login' ? portalCopy.points : portalCopy_customer())" x-bind:key="point">
                    <li x-text="point"></li>
                </template>
            </ul>
        </aside>

        <div class="auth-card">
            <template x-if="route.name === 'login'">
                <div>
                    <h1 class="display h-page" x-text="portalCopy.title"></h1>
                    <p class="muted" x-text="portalCopy.sub"></p>
                    <form class="form" style="margin-top:22px" x-on:submit.prevent="submitLogin()" novalidate>
                        <p class="alert" role="alert" x-show="formError" x-text="formError"></p>
                        <div class="field">
                            <label class="field__label" for="l-email">Email</label>
                            <input id="l-email" class="input" type="email" autocomplete="email" required x-model="form.email" x-bind:class="{ 'input--bad': formErrors.email }">
                            <span class="field__error" x-show="formErrors.email" x-text="fieldError(formErrors, 'email')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="l-pass">Password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="l-pass" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="current-password" required x-model="form.password" x-bind:class="{ 'input--bad': formErrors.password }">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                            <span class="field__error" x-show="formErrors.password" x-text="fieldError(formErrors, 'password')"></span>
                        </div>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="busy" x-text="busy ? 'Logging in\u2026' : 'Log in'"></button>
                    </form>
                    <template x-if="portal === 'customer'">
                        <div>
                            <p class="auth__alt"><a href="#/forgot">Forgot your password?</a></p>
                            <p class="auth__alt">New to Zwiggy? <a href="#/register">Create an account</a></p>
                            <div class="partner-links">
                                <p class="partner-links__title">Partners and staff</p>
                                <a href="#/restaurant/login">Restaurant login</a>
                                <a href="#/delivery/login">Delivery partner login</a>
                                <a href="#/admin/login">Admin login</a>
                            </div>
                        </div>
                    </template>
                    <template x-if="portal !== 'customer'">
                        <div>
                            <template x-if="portal === 'restaurant'"><p class="auth__alt">Want to list your restaurant? <a href="#/partner/restaurant">Apply to join</a></p></template>
                            <template x-if="portal === 'delivery'"><p class="auth__alt">Want to deliver with Zwiggy? <a href="#/partner/delivery">Apply to join</a></p></template>
                            <p class="auth__alt muted">Ordering food? <a href="#/login">Customer login</a></p>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="route.name === 'register'">
                <div>
                    <h1 class="display h-page">Create your account</h1>
                    <p class="muted">It takes a minute. We use your phone number only to reach you about a delivery.</p>
                    <form class="form" style="margin-top:22px" x-on:submit.prevent="submitRegister()" novalidate>
                        <p class="alert" role="alert" x-show="formError" x-text="formError"></p>
                        <div class="field">
                            <label class="field__label" for="r-name">Full name</label>
                            <input id="r-name" class="input" type="text" autocomplete="name" required x-model="form.name" x-bind:class="{ 'input--bad': formErrors.name }">
                            <span class="field__error" x-show="formErrors.name" x-text="fieldError(formErrors, 'name')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="r-email">Email</label>
                            <input id="r-email" class="input" type="email" autocomplete="email" required x-model="form.email" x-bind:class="{ 'input--bad': formErrors.email }">
                            <span class="field__error" x-show="formErrors.email" x-text="fieldError(formErrors, 'email')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="r-phone">Phone <span class="muted">(optional)</span></label>
                            <input id="r-phone" class="input" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel-national" x-model="form.phone" x-bind:class="{ 'input--bad': formErrors.phone }">
                            <span class="field__hint">10 digits, starting with 6 to 9.</span>
                            <span class="field__error" x-show="formErrors.phone" x-text="fieldError(formErrors, 'phone')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="r-pass">Password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="r-pass" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password" x-bind:class="{ 'input--bad': formErrors.password }">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                            <span class="field__hint">At least 8 characters, with letters and numbers.</span>
                            <span class="field__error" x-show="formErrors.password" x-text="fieldError(formErrors, 'password')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="r-pass2">Confirm password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="r-pass2" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password_confirmation">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="busy" x-text="busy ? 'Creating account\u2026' : 'Create account'"></button>
                    </form>
                    <p class="auth__alt">Already have an account? <a href="#/login">Log in</a></p>
                </div>
            </template>

            <template x-if="route.name === 'forgot'">
                <div>
                    <h1 class="display h-page">Reset your password</h1>
                    <p class="muted">Enter the email you signed up with and we&rsquo;ll send you a link.</p>
                    <p class="alert alert--good" role="status" x-show="formDone" x-text="formDone" style="margin-top:18px"></p>
                    <form class="form" style="margin-top:22px" x-show="!formDone" x-on:submit.prevent="submitForgot()" novalidate>
                        <p class="alert" role="alert" x-show="formError" x-text="formError"></p>
                        <div class="field">
                            <label class="field__label" for="f-email">Email</label>
                            <input id="f-email" class="input" type="email" autocomplete="email" required x-model="form.email" x-bind:class="{ 'input--bad': formErrors.email }">
                            <span class="field__error" x-show="formErrors.email" x-text="fieldError(formErrors, 'email')"></span>
                        </div>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="busy" x-text="busy ? 'Sending\u2026' : 'Send reset link'"></button>
                    </form>
                    <p class="auth__alt"><a href="#/login">Back to log in</a></p>
                </div>
            </template>

            <template x-if="route.name === 'reset'">
                <div>
                    <h1 class="display h-page">Choose a new password</h1>
                    <p class="muted" x-text="'For ' + (route.query.email || 'your account') + '.'"></p>
                    <form class="form" style="margin-top:22px" x-on:submit.prevent="submitReset()" novalidate>
                        <p class="alert" role="alert" x-show="formError" x-text="formError"></p>
                        <div class="field">
                            <label class="field__label" for="n-pass">New password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="n-pass" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password" x-bind:class="{ 'input--bad': formErrors.password }">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                            <span class="field__hint">At least 8 characters, with letters and numbers.</span>
                            <span class="field__error" x-show="formErrors.password" x-text="fieldError(formErrors, 'password')"></span>
                        </div>
                        <div class="field">
                            <label class="field__label" for="n-pass2">Confirm new password</label>
                            <div class="pw" x-data="{ show: false }">
                                <input id="n-pass2" class="input" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" required x-model="form.password_confirmation">
                                <button type="button" class="pw__eye" x-on:click="show = !show" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show">
                                    <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="busy" x-text="busy ? 'Saving\u2026' : 'Save password'"></button>
                    </form>
                </div>
            </template>
        </div>
    </div>
</template>
