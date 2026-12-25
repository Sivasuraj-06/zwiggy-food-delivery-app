<template x-if="route.name === 'restaurant'">
    <div>
        <a class="crumb" href="#/">All restaurants</a>

        <template x-if="loading.restaurant">
            <div><div class="skeleton skeleton--hero"></div><div class="skeleton"></div><div class="skeleton"></div></div>
        </template>

        <template x-if="notFound">
            <div class="empty">
                <h1 class="empty__title">We couldn't find that restaurant</h1>
                <p class="muted">It may have closed or the link is out of date.</p>
                <a class="btn btn-dark" href="#/">See all restaurants</a>
            </div>
        </template>

        <template x-if="restaurant">
            <div class="menu-layout">
                <div class="menu-main">
                    <header class="rhero2" x-bind:class="{ 'rhero2--closed': !restaurant.is_open }">
                        <div class="rhero2__cover" x-bind:data-n="heroImages.length || 0" aria-hidden="true">
                            <template x-for="(src, i) in heroImages" x-bind:key="i"><img x-bind:src="img(src)" alt=""></template>
                            <div class="rhero2__art" x-show="!heroImages.length">
                                <img x-bind:src="foodArt(restaurant.cuisine, restaurant.cuisine)" alt="">
                                <img x-bind:src="foodArt(restaurant.name + ' fries', '')" alt="">
                                <img x-bind:src="foodArt('x ' + restaurant.name, '')" alt="">
                            </div>
                        </div>
                        <div class="rhero2__info">
                            <span class="rhero2__logo"><img x-show="restaurant.logo" x-bind:src="img(restaurant.logo)" alt=""><img x-show="!restaurant.logo" x-bind:src="foodArt(restaurant.cuisine, restaurant.cuisine)" alt=""></span>
                            <div class="rhero2__text">
                                <h1 class="display rhero2__name" x-text="restaurant.name"></h1>
                                <p class="rhero2__meta">
                                    <span class="rhero2__tag" x-text="restaurant.cuisine"></span>
                                    <span class="rhero2__rating" x-show="restaurant.ratings_count > 0">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l3 6.9 7.5.7-5.7 5 1.7 7.4L12 18l-6.5 4 1.7-7.4-5.7-5 7.5-.7z"/></svg>
                                        <strong x-text="Number(restaurant.avg_rating).toFixed(1)"></strong>
                                        <span x-text="'(' + restaurant.ratings_count + ' ratings)'"></span>
                                    </span>
                                    <span class="rhero2__open" x-bind:class="{ 'rhero2__open--closed': !restaurant.is_open }" x-text="restaurant.is_open ? 'Open now' : 'Closed right now'"></span>
                                </p>
                                <p class="rhero2__about" x-show="restaurant.description || restaurant.address">
                                    <span x-text="restaurant.description"></span>
                                    <span class="muted" x-show="restaurant.address" x-text="restaurant.address"></span>
                                </p>
                            </div>
                        </div>
                    </header>

                    <p class="alert alert--info" x-show="!restaurant.is_open">This restaurant is closed, so you can't add dishes right now.</p>

                    <p class="menu-empty" x-show="!menuGroups.length && !loading.restaurant"><strong>No dishes are on the menu right now.</strong> <span class="muted">Check back soon, or try another restaurant.</span></p>

                    <div class="menu-bar" x-show="menuGroups.length">
                        <nav class="menu-bar__cats" aria-label="Menu categories">
                            <template x-for="(g, i) in filteredGroups" x-bind:key="g.name">
                                <button type="button" class="catpill" x-bind:aria-current="activeCat === i ? 'true' : null" x-on:click="scrollToCat(i)">
                                    <span x-text="g.name"></span> <span class="catpill__n" x-text="g.items.length"></span>
                                </button>
                            </template>
                        </nav>
                        <div class="menu-bar__find">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                            <label class="sr-only" for="menu-find">Search this menu</label>
                            <input id="menu-find" type="search" placeholder="Search this menu" autocomplete="off" x-model="menuQuery" x-on:input="activeCat = 0">
                        </div>
                    </div>

                    <div class="empty empty--small" x-show="menuQuery && !filteredGroups.length">
                        <p class="empty__title">Nothing on this menu matches &ldquo;<span x-text="menuQuery"></span>&rdquo;</p>
                        <button type="button" class="link-btn" x-on:click="menuQuery = ''">Clear search</button>
                    </div>

                    <template x-for="(g, gi) in filteredGroups" x-bind:key="g.name">
                        <section class="cat" x-bind:id="'cat-' + gi" x-bind:aria-labelledby="'cat-h-' + gi">
                            <h2 class="display h-section cat__title" x-bind:id="'cat-h-' + gi" x-text="g.name"></h2>
                            <ul class="dgrid">
                                <template x-for="d in g.items" x-bind:key="d.id">
                                    <li class="dcard" x-bind:class="{ 'dcard--out': !d.in_stock, 'dcard--in': qty(d.id) > 0 }">
                                        <div class="dcard__text">
                                            <h3 class="dcard__name" x-text="d.name"></h3>
                                            <p class="dcard__price" x-text="money(d.price_paise)"></p>
                                            <p class="dcard__desc" x-show="d.description" x-text="d.description"></p>
                                        </div>
                                        <div class="dcard__side">
                                            <div class="dcard__photo"><img x-show="d.image" x-bind:src="img(d.image)" alt="" loading="lazy"><img x-show="!d.image" class="dcard__art" x-bind:src="foodArt(d.name, restaurant.cuisine)" alt="" aria-hidden="true"></div>
                                            <div class="dcard__action">
                                                <template x-if="!d.in_stock"><span class="dcard__out">Sold out</span></template>
                                                <template x-if="d.in_stock && qty(d.id) === 0">
                                                    <button type="button" class="addbtn" x-bind:disabled="!restaurant.is_open" x-bind:aria-label="'Add ' + d.name" x-on:click="setQty(d, 1)">Add</button>
                                                </template>
                                                <template x-if="d.in_stock && qty(d.id) > 0">
                                                    <div class="stepper stepper--pop" role="group" x-bind:aria-label="'Quantity of ' + d.name">
                                                        <button type="button" class="stepper__btn" aria-label="Remove one" x-on:click="setQty(d, qty(d.id) - 1)">&minus;</button>
                                                        <span class="stepper__qty" x-text="qty(d.id)"></span>
                                                        <button type="button" class="stepper__btn" aria-label="Add one" x-on:click="setQty(d, qty(d.id) + 1)">+</button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </section>
                    </template>
                </div>

                <aside class="bill-aside bill-aside--desktop" aria-label="Bill">
                    <div x-data="{ mode: 'aside' }">
                        @include('partials.bill')
                    </div>
                </aside>
            </div>
        </template>
    </div>
</template>
