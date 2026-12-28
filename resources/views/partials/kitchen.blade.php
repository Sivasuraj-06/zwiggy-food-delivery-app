<template x-if="route.name === 'kitchen' && user && isOwner">
    <div>
        <div class="dash-head">
            <h1 class="display h-page">Kitchen</h1>
            <div class="dash-head__shops">
                <template x-for="r in kitchen.restaurants" x-bind:key="r.id">
                    <div class="shop-switch">
                        <span class="shop-switch__name" x-text="r.name"></span>
                        <template x-if="r.approval_status === 'approved'">
                            <button type="button" class="btn btn-small" x-bind:class="r.is_open ? 'btn-ghost' : 'btn-danger'" x-on:click="toggleOpen(r)" x-text="r.is_open ? 'Open: pause orders' : 'Closed: reopen'"></button>
                        </template>
                        <template x-if="r.approval_status !== 'approved'">
                            <span class="pill" x-text="r.approval_status === 'rejected' ? 'Not approved' : 'Waiting for approval'"></span>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        <div class="tabs" role="tablist" aria-label="Kitchen sections">
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'new' }" x-bind:aria-selected="kitchen.tab === 'new'" x-on:click="kitchen.tab = 'new'">New <span class="tab__n" x-text="kitchenGroups.new.length"></span></button>
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'cooking' }" x-bind:aria-selected="kitchen.tab === 'cooking'" x-on:click="kitchen.tab = 'cooking'">Cooking <span class="tab__n" x-text="kitchenGroups.cooking.length"></span></button>
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'road' }" x-bind:aria-selected="kitchen.tab === 'road'" x-on:click="kitchen.tab = 'road'">On the road <span class="tab__n" x-text="kitchenGroups.road.length"></span></button>
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'done' }" x-bind:aria-selected="kitchen.tab === 'done'" x-on:click="kitchen.tab = 'done'">Past</button>
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'menu' }" x-bind:aria-selected="kitchen.tab === 'menu'" x-on:click="kitchen.tab = 'menu'; loadKitchenMenu()">Menu</button>
            <button type="button" role="tab" class="tab" x-bind:class="{ 'tab--on': kitchen.tab === 'profile' }" x-bind:aria-selected="kitchen.tab === 'profile'" x-on:click="kitchen.tab = 'profile'">Restaurant</button>
        </div>

        <template x-if="kitchen.loading"><div><div class="skeleton"></div><div class="skeleton"></div></div></template>

        <template x-if="kitchen.tab !== 'menu' && kitchen.tab !== 'profile' && !kitchen.loading">
            <div class="jobs">
                <template x-if="kitchenGroups[kitchen.tab].length === 0">
                    <div class="empty">
                        <h2 class="empty__title" x-text="kitchen.tab === 'new' ? 'No new orders' : 'Nothing here'"></h2>
                        <p class="muted" x-text="kitchen.tab === 'new' ? 'New orders appear here the moment a customer pays or places a cash order.' : 'Orders show up in this list as they move along.'"></p>
                    </div>
                </template>

                <template x-for="o in kitchenGroups[kitchen.tab]" x-bind:key="o.id">
                    <article class="job">
                        <header class="job__head">
                            <strong class="num" x-text="o.reference"></strong>
                            <span class="pill" x-bind:class="pillClass(o.status)" x-text="statusLabel(o.status)"></span>
                            <span class="muted small" x-text="when(o.placed_at || o.created_at)"></span>
                        </header>
                        <ul class="job__items">
                            <template x-for="(it, i) in o.items" x-bind:key="i">
                                <li><span class="num" x-text="it.quantity + ' \u00D7'"></span> <span x-text="it.name"></span></li>
                            </template>
                        </ul>
                        <p class="job__meta">
                            <strong x-text="money(o.pricing.total_paise)"></strong>
                            <span class="muted" x-text="o.payment_method === 'cod' ? 'Cash on delivery' : 'Paid online'"></span>
                            <span class="muted" x-show="o.eco_packaging">Eco packaging</span>
                        </p>
                        <div class="job__actions">
                            <template x-if="o.status === 'PLACED'">
                                <div class="job__buttons">
                                    <button type="button" class="btn btn-primary" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'ACCEPTED')">Accept order</button>
                                    <button type="button" class="btn btn-ghost" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'CANCELLED', 'Declined by the restaurant')">Decline</button>
                                </div>
                            </template>
                            <template x-if="o.status === 'ACCEPTED'">
                                <div class="job__buttons">
                                    <button type="button" class="btn btn-primary" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'PREPARING')">Start cooking</button>
                                    <button type="button" class="btn btn-ghost" x-bind:disabled="busyOrder === o.id" x-on:click="setStatus(o, 'CANCELLED', 'Cancelled by the restaurant')">Cancel</button>
                                </div>
                            </template>
                            <template x-if="o.status === 'PREPARING'">
                                <p class="muted small" style="margin:0">Ready. Waiting for a courier to pick it up.</p>
                            </template>
                            <template x-if="o.status === 'OUT_FOR_DELIVERY'">
                                <p class="muted small" style="margin:0">With the courier.</p>
                            </template>
                        </div>
                    </article>
                </template>
            </div>
        </template>

        <template x-if="kitchen.tab === 'profile'">
            <div class="profile-grid">
                <template x-for="r in kitchen.restaurants" x-bind:key="r.id">
                    <section class="profile-card">
                        <h2 class="h-section" x-text="r.name"></h2>
                        <div class="profile-card__media">
                            <div>
                                <p class="field__label">Logo</p>
                                <div class="uploader">
                                    <div class="uploader__thumb"><img x-show="r.logo" x-bind:src="img(r.logo)" alt="Logo"><span x-show="!r.logo" class="muted small">No logo</span></div>
                                    <label class="btn btn-ghost btn-small uploader__btn" x-bind:for="'logo-' + r.id" x-text="r.logo ? 'Change logo' : 'Upload logo'"></label>
                                    <input class="sr-only" type="file" accept="image/png,image/jpeg,image/webp" x-bind:id="'logo-' + r.id" x-on:change="uploadRestaurantImage(r, 'logo', $event)">
                                    <button type="button" class="link-btn" x-show="r.logo" x-on:click="removeRestaurantImage(r, 'logo')">Remove</button>
                                    <span class="field__hint">Square, at least 500 x 500 px. Keep the mark in the middle.</span>
                                </div>
                            </div>
                            <div>
                                <p class="field__label">Cover photo</p>
                                <div class="uploader">
                                    <div class="uploader__thumb uploader__thumb--wide"><img x-show="r.image" x-bind:src="img(r.image)" alt="Cover"><span x-show="!r.image" class="muted small">No cover</span></div>
                                    <label class="btn btn-ghost btn-small uploader__btn" x-bind:for="'cover-' + r.id" x-text="r.image ? 'Change cover' : 'Upload cover'"></label>
                                    <input class="sr-only" type="file" accept="image/png,image/jpeg,image/webp" x-bind:id="'cover-' + r.id" x-on:change="uploadRestaurantImage(r, 'cover', $event)">
                                    <button type="button" class="link-btn" x-show="r.image" x-on:click="removeRestaurantImage(r, 'cover')">Remove</button>
                                    <span class="field__hint">Wide, 3:1, about 1500 x 500 px. Keep the subject in the middle half.</span>
                                </div>
                            </div>
                        </div>
                        <form class="form" x-on:submit.prevent="saveProfile(r)">
                            <div class="field">
                                <label class="field__label" x-bind:for="'addr-' + r.id">Address</label>
                                <input class="input" type="text" maxlength="255" x-bind:id="'addr-' + r.id" x-model="r.address">
                            </div>
                            <div class="field">
                                <label class="field__label" x-bind:for="'desc-' + r.id">About the restaurant</label>
                                <textarea class="input" rows="3" maxlength="2000" x-bind:id="'desc-' + r.id" x-model="r.description"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary btn-small">Save details</button>
                        </form>
                    </section>
                </template>
            </div>
        </template>

        <template x-if="kitchen.tab === 'menu'">
            <div>
                <div class="field" style="max-width:320px" x-show="kitchen.restaurants.length > 1">
                    <label class="field__label" for="k-rest">Restaurant</label>
                    <select id="k-rest" class="input" x-model.number="kitchen.menuRestaurantId" x-on:change="loadKitchenMenu()">
                        <template x-for="r in kitchen.restaurants" x-bind:key="r.id"><option x-bind:value="r.id" x-text="r.name"></option></template>
                    </select>
                </div>
                <div class="dish-bar">
                    <button type="button" class="btn btn-primary btn-small" x-show="!kitchen.dish" x-on:click="newDish()">Add a dish</button>
                </div>
                <template x-if="kitchen.dish">
                    <form class="form dish-form" x-on:submit.prevent="saveDish()" novalidate>
                        <h2 class="h-section" x-text="kitchen.dish.id ? 'Edit dish' : 'Add a dish'"></h2>
                        <div class="field">
                            <label class="field__label" for="d-name">Name</label>
                            <input id="d-name" class="input" type="text" maxlength="120" x-model="kitchen.dish.name" x-bind:class="{ 'input--bad': kitchen.dishErrors.name }">
                            <span class="field__error" x-show="kitchen.dishErrors.name" x-text="fieldError(kitchen.dishErrors, 'name')"></span>
                        </div>
                        <div class="dish-form__row">
                            <div class="field">
                                <label class="field__label" for="d-cat">Category</label>
                                <input id="d-cat" class="input" type="text" maxlength="60" x-model="kitchen.dish.category">
                            </div>
                            <div class="field">
                                <label class="field__label" for="d-price">Price (rupees)</label>
                                <input id="d-price" class="input" type="number" min="1" step="0.5" inputmode="decimal" x-model="kitchen.dish.price" x-bind:class="{ 'input--bad': kitchen.dishErrors.price_paise }">
                                <span class="field__error" x-show="kitchen.dishErrors.price_paise" x-text="fieldError(kitchen.dishErrors, 'price_paise')"></span>
                            </div>
                            <div class="field">
                                <label class="field__label" for="d-stock">Stock</label>
                                <input id="d-stock" class="input" type="number" min="0" inputmode="numeric" placeholder="Unlimited" x-model="kitchen.dish.stock">
                            </div>
                        </div>
                        <div class="field">
                            <span class="field__label">Photo <span class="muted">(optional)</span></span>
                            <div class="uploader">
                                <div class="uploader__thumb uploader__thumb--wide"><img x-show="kitchen.dish.preview" x-bind:src="kitchen.dish.preview" alt="Dish photo preview"><span x-show="!kitchen.dish.preview" class="muted small">No photo</span></div>
                                <label class="btn btn-ghost btn-small uploader__btn" for="d-photo" x-text="kitchen.dish.preview ? 'Change photo' : 'Add photo'"></label>
                                <input id="d-photo" class="sr-only" type="file" accept="image/png,image/jpeg,image/webp" x-on:change="pickDishPhoto($event)">
                                <button type="button" class="link-btn" x-show="kitchen.dish.preview" x-on:click="dropDishPhoto()">Remove photo</button>
                                <span class="field__hint">4:3, about 1200 x 900 px (at least 800 x 600). Cropped from the centre.</span>
                            </div>
                        </div>
                        <div class="field">
                            <label class="field__label" for="d-desc">Description <span class="muted">(optional)</span></label>
                            <input id="d-desc" class="input" type="text" maxlength="1000" x-model="kitchen.dish.description">
                        </div>
                        <div class="job__buttons">
                            <button type="submit" class="btn btn-primary" x-bind:disabled="kitchen.dishBusy" x-text="kitchen.dishBusy ? 'Saving\u2026' : (kitchen.dish.id ? 'Save changes' : 'Add dish')"></button>
                            <button type="button" class="btn btn-ghost" x-on:click="kitchen.dish = null">Cancel</button>
                        </div>
                    </form>
                </template>
                <ul class="menu-admin">
                    <template x-for="d in kitchen.menu" x-bind:key="d.id">
                        <li class="menu-admin__row">
                            <div class="menu-admin__who">
                                <span class="menu-admin__thumb"><img x-show="d.image" x-bind:src="img(d.image)" alt="" loading="lazy"></span>
                                <span>
                                    <strong x-text="d.name"></strong>
                                    <span class="muted small" x-text="d.category + (d.stock !== null && d.stock !== undefined ? ' \u00B7 ' + d.stock + ' in stock' : '')"></span>
                                </span>
                            </div>
                            <span class="num" x-text="money(d.price_paise)"></span>
                            <span class="menu-admin__acts">
                                <button type="button" class="btn btn-small" x-bind:class="d.is_available ? 'btn-ghost' : 'btn-danger'" x-on:click="toggleDish(d)" x-text="d.is_available ? 'On the menu' : 'Sold out'"></button>
                                <button type="button" class="link-btn" x-on:click="editDish(d)">Edit</button>
                                <button type="button" class="link-btn" x-on:click="deleteDish(d)">Remove</button>
                            </span>
                        </li>
                    </template>
                </ul>
                <p class="muted" x-show="kitchen.menu.length === 0">No dishes yet. Add your first dish so customers can order.</p>
            </div>
        </template>
    </div>
</template>
