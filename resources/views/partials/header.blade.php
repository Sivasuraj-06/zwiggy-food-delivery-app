<header class="site-header" x-bind:class="{ 'site-header--stuck': scrolled }">
    <div class="wrap site-header__inner">
        <a class="brand" href="#/" aria-label="Zwiggy home">
            <img class="brand__mark" src="{{ asset('img/logo.svg') }}" alt="">
            <span class="brand__name">Zwiggy</span>
        </a>

        <nav class="site-nav" aria-label="Main">
            <template x-if="user && isCustomer">
                <a class="nav-link" href="#/orders" x-bind:aria-current="(route.name === 'orders' || route.name === 'order') ? 'page' : null">Orders</a>
            </template>
            <template x-if="user && isOwner">
                <a class="nav-link" href="#/kitchen" x-bind:aria-current="route.name === 'kitchen' ? 'page' : null">Kitchen</a>
            </template>
            <template x-if="user && isCourier">
                <a class="nav-link" href="#/deliveries" x-bind:aria-current="route.name === 'deliveries' ? 'page' : null">Deliveries</a>
            </template>
            <template x-if="user && isAdmin">
                <a class="nav-link" href="#/admin" x-bind:aria-current="route.name === 'admin' ? 'page' : null">Dashboard</a>
            </template>
            <template x-if="user && isCustomer">
                <button type="button" class="btn btn-ghost btn-small nav-bill" x-bind:class="{ 'nav-bill--bump': bump }" x-on:click="openSheet()">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2l-2 4v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6l-2-4z"/><path d="M4 6h16"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span>Bill</span> <span class="nav-bill__count" x-text="cartCount"></span>
                    <span class="nav-bill__total" x-show="cartCount > 0" x-text="money(cartTotal)"></span>
                </button>
            </template>
            <template x-if="user">
                <a class="nav-user" href="#/profile" title="Your profile" x-bind:aria-current="route.name === 'profile' ? 'page' : null" x-text="user.name"></a>
            </template>
            <template x-if="user">
                <button type="button" class="link-btn" x-on:click="logout()">Log out</button>
            </template>
            <template x-if="!user && route.name !== 'apply' && !(route.name === 'login' && portal !== 'customer')">
                <a class="nav-link" href="#/login">Log in</a>
            </template>
            <template x-if="!user && route.name !== 'apply' && !(route.name === 'login' && portal !== 'customer')">
                <a class="btn btn-dark btn-small" href="#/register">Sign up</a>
            </template>
        </nav>
    </div>
</header>
