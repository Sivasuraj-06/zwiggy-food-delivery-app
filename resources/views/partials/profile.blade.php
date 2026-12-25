<template x-if="route.name === 'profile' && user">
    <div class="profile">
        <h1 class="display h-page" style="margin-bottom:6px">Your profile</h1>
        <p class="muted" x-text="({ customer: 'Customer', owner: 'Restaurant owner', delivery: 'Delivery partner', admin: 'Administrator' })[user.role] + ' account'"></p>

        <section class="panel">
            <h2 class="panel__title">Your details</h2>
            <form class="form-grid" x-on:submit.prevent="saveMyProfile()" novalidate>
                <div class="field">
                    <label class="field__label" for="pf-name">Full name</label>
                    <input id="pf-name" class="input" type="text" autocomplete="name" x-model="profile.name" x-bind:class="{ 'input--bad': profile.errors.name }">
                    <span class="field__error" x-show="profile.errors.name" x-text="fieldError(profile.errors, 'name')"></span>
                </div>
                <div class="field">
                    <label class="field__label" for="pf-phone">Phone number</label>
                    <input id="pf-phone" class="input" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel" placeholder="10 digits" x-model="profile.phone" x-bind:class="{ 'input--bad': profile.errors.phone }">
                    <span class="field__error" x-show="profile.errors.phone" x-text="fieldError(profile.errors, 'phone')"></span>
                </div>
                <div class="field field--wide">
                    <label class="field__label" for="pf-email">Email</label>
                    <input id="pf-email" class="input" type="email" x-bind:value="user.email" disabled>
                    <span class="field__hint">Your email is your login, so it can&rsquo;t be changed here.</span>
                </div>
                <div class="field--wide">
                    <button type="submit" class="btn btn-dark" x-bind:disabled="profile.saving" x-text="profile.saving ? 'Saving...' : 'Save changes'"></button>
                </div>
            </form>
        </section>

        <template x-if="isCustomer">
            <section class="panel">
                <div class="panel__head">
                    <h2 class="panel__title">Delivery addresses</h2>
                    <button type="button" class="btn btn-ghost btn-small" x-show="!addrEdit" x-on:click="startAddr(null)">Add an address</button>
                </div>

                <p class="muted" x-show="!addresses.length && !addrEdit">No saved addresses yet. Add one and we will place it on the map for you.</p>

                <ul class="addr-list" x-show="addresses.length">
                    <template x-for="a in addresses" x-bind:key="a.id">
                        <li class="addr-item">
                            <div class="addr-item__body">
                                <strong x-text="a.label || 'Address'"></strong>
                                <span class="tag" x-show="a.is_default">Default</span>
                                <span class="tag tag--map" x-show="a.latitude !== null && a.latitude !== undefined">On the map</span>
                                <span class="tag tag--warn" x-show="a.latitude === null || a.latitude === undefined">Not on the map</span>
                                <p class="muted small" style="margin:4px 0 0" x-text="[a.line1, a.line2, a.city, a.pincode].filter(Boolean).join(', ') + ' | ' + a.phone"></p>
                            </div>
                            <div class="addr-item__actions">
                                <button type="button" class="link-btn" x-on:click="startAddr(a)">Edit</button>
                                <button type="button" class="link-btn" x-show="!a.is_default" x-on:click="makeDefaultAddr(a)">Make default</button>
                                <button type="button" class="link-btn link-btn--danger" x-on:click="deleteAddr(a)">Delete</button>
                            </div>
                        </li>
                    </template>
                </ul>

                <form class="addr-form addr-form--open" x-show="addrEdit" x-cloak x-on:submit.prevent="saveAddr()" novalidate>
                    <h3 class="panel__sub" x-text="addrEdit && addrEdit.id ? 'Edit address' : 'New address'"></h3>
                    <template x-if="addrEdit">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="pa-label">Name this address</label>
                                <input id="pa-label" class="input" type="text" x-model="addrEdit.label" placeholder="Home, Work">
                            </div>
                            <div class="field">
                                <label class="field__label" for="pa-phone">Phone number</label>
                                <input id="pa-phone" class="input" type="tel" inputmode="numeric" maxlength="10" x-model="addrEdit.phone" x-bind:class="{ 'input--bad': addrEditErrors.phone }" placeholder="10 digits">
                                <span class="field__error" x-show="addrEditErrors.phone" x-text="fieldError(addrEditErrors, 'phone')"></span>
                            </div>
                            <div class="field field--wide">
                                <label class="field__label" for="pa-line1">Street address</label>
                                <input id="pa-line1" class="input" type="text" x-model="addrEdit.line1" x-bind:class="{ 'input--bad': addrEditErrors.line1 }">
                                <span class="field__error" x-show="addrEditErrors.line1" x-text="fieldError(addrEditErrors, 'line1')"></span>
                            </div>
                            <div class="field field--wide">
                                <label class="field__label" for="pa-line2">Area or landmark <span class="muted">(optional)</span></label>
                                <input id="pa-line2" class="input" type="text" x-model="addrEdit.line2">
                            </div>
                            <div class="field">
                                <label class="field__label" for="pa-city">City</label>
                                <input id="pa-city" class="input" type="text" x-model="addrEdit.city" x-bind:class="{ 'input--bad': addrEditErrors.city }">
                                <span class="field__error" x-show="addrEditErrors.city" x-text="fieldError(addrEditErrors, 'city')"></span>
                            </div>
                            <div class="field">
                                <label class="field__label" for="pa-pin">PIN code</label>
                                <input id="pa-pin" class="input" type="text" inputmode="numeric" maxlength="6" x-model="addrEdit.pincode" x-bind:class="{ 'input--bad': addrEditErrors.pincode }">
                                <span class="field__error" x-show="addrEditErrors.pincode" x-text="fieldError(addrEditErrors, 'pincode')"></span>
                            </div>
                            <div class="field field--wide">
                                <span class="field__label">Map location</span>
                                <div class="uploader">
                                    <button type="button" class="btn btn-ghost btn-small" x-on:click="pinEditingAddress()" x-text="addrEdit.pinned ? 'Update pinned location' : 'Pin my current location'"></button>
                                    <span class="muted small" x-text="addrEdit.pinned ? 'Pinned. This replaces the lookup from the address text.' : 'Optional. Without a pin we place the address on the map from its text.'"></span>
                                </div>
                            </div>
                            <div class="field--wide" style="display:flex;gap:10px">
                                <button type="submit" class="btn btn-dark btn-small" x-bind:disabled="addrBusy" x-text="addrBusy ? 'Saving...' : 'Save address'"></button>
                                <button type="button" class="btn btn-ghost btn-small" x-on:click="addrEdit = null">Cancel</button>
                            </div>
                        </div>
                    </template>
                </form>
            </section>
        </template>

        <section class="panel">
            <h2 class="panel__title">Change password</h2>
            <form class="form-grid" x-on:submit.prevent="changePassword()" novalidate>
                <div class="field field--wide">
                    <label class="field__label" for="pw-current">Current password</label>
                    <input id="pw-current" class="input" type="password" autocomplete="current-password" x-model="pw.current_password" x-bind:class="{ 'input--bad': pw.errors.current_password }">
                    <span class="field__error" x-show="pw.errors.current_password" x-text="fieldError(pw.errors, 'current_password')"></span>
                </div>
                <div class="field">
                    <label class="field__label" for="pw-new">New password</label>
                    <input id="pw-new" class="input" type="password" autocomplete="new-password" x-model="pw.password" x-bind:class="{ 'input--bad': pw.errors.password }">
                    <span class="field__error" x-show="pw.errors.password" x-text="fieldError(pw.errors, 'password')"></span>
                </div>
                <div class="field">
                    <label class="field__label" for="pw-again">Repeat new password</label>
                    <input id="pw-again" class="input" type="password" autocomplete="new-password" x-model="pw.password_confirmation">
                </div>
                <div class="field--wide">
                    <p class="field__hint" style="margin:0 0 10px">At least 8 characters with letters and numbers. You will be signed out everywhere after changing it.</p>
                    <button type="submit" class="btn btn-dark" x-bind:disabled="pw.saving" x-text="pw.saving ? 'Changing...' : 'Change password'"></button>
                </div>
            </form>
        </section>
    </div>
</template>
