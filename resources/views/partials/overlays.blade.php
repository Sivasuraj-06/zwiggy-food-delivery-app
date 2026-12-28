{{-- Mobile bill bar, bill sheet, dialogs and toasts. --}}
<div class="bill-bar" x-show="isCustomer && cart.items.length && (route.name === 'home' || route.name === 'restaurant')" x-cloak>
    <div>
        <div x-text="cartCount + (cartCount === 1 ? ' item' : ' items')"></div>
        <div class="bill-bar__total" x-text="money(cartTotal)"></div>
    </div>
    <button type="button" class="btn btn-primary btn-small" x-on:click="sheetOpen = true">View bill</button>
</div>

<div x-show="sheetOpen" x-cloak>
    <div class="sheet-scrim" x-on:click="sheetOpen = false"></div>
    <div class="sheet" role="dialog" aria-modal="true" aria-label="Your bill"
         x-show="sheetOpen"
         x-transition:enter="sheet-enter" x-transition:enter-start="sheet-from" x-transition:enter-end="sheet-to">
        <div class="sheet__head"><button type="button" class="btn btn-ghost btn-small" x-on:click="sheetOpen = false">Close</button></div>
        <div x-data="{ mode: 'aside' }">
            @include('partials.bill')
        </div>
    </div>
</div>

<template x-if="modal">
    <div class="modal-scrim" x-on:click.self="modal = null">
        <div class="modal" role="alertdialog" aria-modal="true" aria-labelledby="modal-title">
            <template x-if="modal.type === 'switch'">
                <div>
                    <h2 id="modal-title" class="step__title">Start a new bill?</h2>
                    <p>Your bill has dishes from another restaurant. An order can only come from one place, so adding this dish clears your current bill.</p>
                    <div class="modal__actions">
                        <button type="button" class="btn btn-dark" x-on:click="confirmSwitch()">Clear bill and add</button>
                        <button type="button" class="btn btn-ghost" x-on:click="modal = null">Keep my bill</button>
                    </div>
                </div>
            </template>
            <template x-if="modal.type === 'cancel'">
                <div>
                    <h2 id="modal-title" class="step__title">Cancel this order?</h2>
                    <p>The restaurant hasn't accepted it yet, so you can cancel for free. Online payments are refunded.</p>
                    <div class="modal__actions">
                        <button type="button" class="btn btn-danger" x-on:click="confirmCancel()">Cancel order</button>
                        <button type="button" class="btn btn-ghost" x-on:click="modal = null">Keep order</button>
                    </div>
                </div>
            </template>
            <template x-if="modal.type === 'verify'">
                <div>
                    <h2 id="modal-title" class="step__title">Verify your email to order</h2>
                    <p>We sent a link to <strong x-text="user ? user.email : 'your email'"></strong>. Open it and this window closes by itself.</p>
                    <p class="muted small">Can&rsquo;t find it? Check your spam folder, or send it again.</p>
                    <div class="modal__actions">
                        <button type="button" class="btn btn-dark" x-on:click="resendVerification()">Send the link again</button>
                        <button type="button" class="btn btn-ghost" x-on:click="modal = null">Close</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

<div class="toasts" aria-live="polite" aria-atomic="false">
    <template x-for="t in toasts" x-bind:key="t.id">
        <div class="toast" x-bind:class="{ 'toast--bad': t.bad }" x-text="t.message"></div>
    </template>
</div>
