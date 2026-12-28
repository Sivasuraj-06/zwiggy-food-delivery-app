<template x-if="route.name === 'home'">
    <div class="home">
        {{-- Hero: search with live suggestions --}}
        <section class="hero2" aria-labelledby="hero-title">
            <div class="hero2__copy">
                <h1 id="hero-title" class="display hero2__title">Hungry? We&rsquo;ve got you.</h1>
                <p class="hero2__lead">Order from kitchens near you. Pay online or on delivery, then follow your food until it reaches your door.</p>

                <form class="finder" role="search" x-on:submit.prevent="submitSearch()" x-on:click.outside="suggest.open = false">
                    <svg class="finder__icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <label class="sr-only" for="q">Search restaurants and dishes</label>
                    <input id="q" class="finder__input" type="text" role="combobox" aria-autocomplete="list" aria-controls="finder-list"
                           x-bind:aria-expanded="suggest.open" x-bind:aria-activedescendant="suggest.active >= 0 ? 'sg-' + suggest.active : null"
                           placeholder="Search for pizza, sushi or a restaurant" autocomplete="off"
                           x-model="searchText" x-on:input="onSearchInput()" x-on:keydown="onSearchKey($event)" x-on:focus="suggest.items.length && (suggest.open = true)">
                    <button class="btn btn-primary finder__go" type="submit">Search</button>

                    <ul id="finder-list" class="finder__list" role="listbox" x-show="suggest.open" x-cloak>
                        <template x-for="(it, i) in suggest.items" x-bind:key="it.key">
                            <li role="option" x-bind:id="'sg-' + i" x-bind:aria-selected="suggest.active === i">
                                <a class="finder__item" x-bind:class="{ 'finder__item--on': suggest.active === i }" x-bind:href="it.href" x-on:click.prevent="pickSuggestion(it)" x-on:mouseenter="suggest.active = i">
                                    <span class="finder__thumb"><img x-show="it.thumb" x-bind:src="img(it.thumb)" alt=""></span>
                                    <span class="finder__text"><strong x-text="it.label"></strong><span class="muted small" x-text="it.kind + (it.sub ? ' \u00B7 ' + it.sub : '')"></span></span>
                                    <span class="finder__price" x-show="it.price" x-text="money(it.price)"></span>
                                </a>
                            </li>
                        </template>
                        <li class="finder__none" x-show="!suggest.items.length && !suggest.busy">Nothing matches yet. Try another word.</li>
                    </ul>
                </form>

                <div class="quick" aria-label="Popular searches">
                    <span class="quick__label">Popular</span>
                    <template x-for="t in ['Biriyani', 'Pizza', 'Sushi', 'Burrito']" x-bind:key="t">
                        <button type="button" class="quick__chip" x-on:click="trySearch(t)" x-text="t"></button>
                    </template>
                </div>
            </div>

            <img class="doodle doodle--2" src="/img/food/drink.svg" alt="" aria-hidden="true">
            <div class="plates hero2__plates" aria-hidden="true">
                <div class="plate plate--a"><img src="/img/food/pizza.svg" alt=""></div>
                <div class="plate plate--b"><img src="/img/food/burger.svg" alt=""></div>
                <div class="plate plate--c"><img src="/img/food/sushi.svg" alt=""></div>
                <div class="plate plate--d"><img src="/img/food/bowl.svg" alt=""></div>
                <svg class="stamp" viewBox="0 0 120 120" role="img" aria-label="Hot and fresh">
                    <defs><path id="stamp-ring" d="M60 60 m-44 0 a44 44 0 1 1 88 0 a44 44 0 1 1 -88 0"/></defs>
                    <g class="stamp__spin"><circle cx="60" cy="60" r="58" fill="#ffb52e"/><text><textPath href="#stamp-ring" startOffset="0" textLength="272" lengthAdjust="spacing">HOT &#8226; FRESH &#8226; FAST &#8226; HOT &#8226; FRESH &#8226; FAST &#8226;</textPath></text></g>
                    <circle cx="60" cy="60" r="26" fill="#14204a"/><path d="M60 46c4 6 9 9 9 16a9 9 0 0 1-18 0c0-4 2-6 4-9 1 3 3 4 4 4-1-4-1-7 1-11z" fill="#ffb52e"/>
                </svg>
            </div>
        </section>

        <div class="bands" aria-hidden="true">
            <div class="band band--blue"><div class="band__track"><span>Hot from the kitchen</span><i></i><span>Straight to your door</span><i></i><span>Pay your way</span><i></i><span>Track every step</span><i></i><span>Hot from the kitchen</span><i></i><span>Straight to your door</span><i></i><span>Pay your way</span><i></i><span>Track every step</span><i></i></div></div>
            <div class="band band--yellow"><div class="band__track band__track--rev"><span>Fresh, local, tasty</span><i></i><span>Your neighbourhood kitchens</span><i></i><span>Order in a minute</span><i></i><span>Fresh, local, tasty</span><i></i><span>Your neighbourhood kitchens</span><i></i><span>Order in a minute</span><i></i></div></div>
        </div>

        <ul class="promises" aria-label="Why order here" x-reveal>
            <li>
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                <span><strong>Live tracking</strong><span class="muted small">See each step and your courier on the way</span></span>
            </li>
            <li>
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 9.5v.01M17.5 14.5v.01"/></svg>
                <span><strong>Pay your way</strong><span class="muted small">Cash on delivery or secure online payment</span></span>
            </li>
            <li>
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                <span><strong>Refund if you cancel</strong><span class="muted small">Cancel before the restaurant accepts</span></span>
            </li>
        </ul>

        {{-- Cuisine tiles --}}
        <section aria-labelledby="cuisine-title" x-show="cuisines.length" x-reveal>
            <h2 id="cuisine-title" class="display h-section">What&rsquo;s on your mind?</h2>
            <div class="tiles" role="group" aria-label="Filter by cuisine">
                <template x-for="c in cuisines" x-bind:key="c">
                    <button type="button" class="tile" x-bind:aria-pressed="filters.cuisine === c" x-on:click="setCuisine(c)">
                        <span class="tile__pic">
                            <img x-show="cuisineImage(c)" x-bind:src="cuisineImage(c)" alt="" loading="lazy">
                            <img x-show="!cuisineImage(c)" class="tile__art" x-bind:src="foodArt(c, c)" alt="">
                        </span>
                        <span class="tile__name" x-text="c"></span>
                    </button>
                </template>
            </div>
        </section>

        {{-- Dish matches --}}
        <template x-if="dishHits.length">
            <section aria-labelledby="dish-title">
                <h2 id="dish-title" class="display h-section">Dishes</h2>
                <ul class="dish-hits">
                    <template x-for="d in dishHits" x-bind:key="d.id">
                        <li>
                            <a class="dish-hit2" x-bind:href="dishLink(d)">
                                <span class="dish-hit2__pic"><img x-bind:src="d.image ? img(d.image) : foodArt(d.name, '')" alt="" loading="lazy"></span>
                                <span class="dish-hit2__text"><strong x-text="d.name"></strong><span class="muted small" x-text="'from ' + (d.restaurant ? d.restaurant.name : '')"></span></span>
                                <span class="price" x-text="money(d.price_paise)"></span>
                            </a>
                        </li>
                    </template>
                </ul>
            </section>
        </template>

        {{-- Restaurants --}}
        <section aria-labelledby="results-title">
            <div class="results-bar">
                <div>
                    <h2 id="results-title" class="display h-section" x-text="resultsTitle"></h2>
                    <p class="muted small results-count" x-show="!loading.home" x-text="restaurants.length + (restaurants.length === 1 ? ' restaurant' : ' restaurants')"></p>
                </div>
                <div class="filters" role="group" aria-label="Refine results">
                    <button type="button" class="chip chip--near" x-show="geo.state !== 'on'" x-bind:disabled="geo.state === 'asking'" x-on:click="useMyLocation()" x-text="geo.state === 'asking' ? 'Finding you...' : 'Near me'"></button>
                    <button type="button" class="chip chip--near" x-show="geo.state !== 'on' && isCustomer" x-on:click="useSavedAddress()">My address</button>
                    <button type="button" class="chip chip--near" aria-pressed="true" x-show="geo.state === 'on'" x-on:click="stopUsingLocation()" title="Stop using my location">Near me &times;</button>
                    <label class="sr-only" for="radius">Distance</label>
                    <select id="radius" class="chip chip--select" x-show="geo.state === 'on'" x-bind:value="filters.radius" x-on:change="applyFilters({ radius: $event.target.value })">
                        <option value="">Any distance</option>
                        <option value="3">Within 3 km</option>
                        <option value="5">Within 5 km</option>
                        <option value="10">Within 10 km</option>
                        <option value="20">Within 20 km</option>
                    </select>
                    <button type="button" class="chip" x-bind:aria-pressed="filters.open" x-on:click="applyFilters({ open: !filters.open })">Open now</button>
                    <button type="button" class="chip" x-bind:aria-pressed="filters.top" x-on:click="applyFilters({ top: !filters.top })">Rated 4.0+</button>
                    <label class="sr-only" for="sort">Sort restaurants</label>
                    <select id="sort" class="chip chip--select" x-bind:value="filters.sort" x-on:change="applyFilters({ sort: $event.target.value })">
                        <option value="distance" x-show="geo.state === 'on'" x-bind:disabled="geo.state !== 'on'">Nearest</option>
                        <option value="rating">Top rated</option>
                        <option value="newest">Newest</option>
                        <option value="name">A to Z</option>
                    </select>
                    <button type="button" class="link-btn small" x-show="filtersActive" x-on:click="clearFilters()">Clear all</button>
                </div>
            </div>

            <template x-if="loading.home">
                <div class="rgrid" aria-hidden="true">
                    <template x-for="n in 4" x-bind:key="n"><div class="rcard rcard--skeleton"><div class="rcard__media"></div><div class="rcard__body"><div class="skeleton-line"></div><div class="skeleton-line skeleton-line--short"></div></div></div></template>
                </div>
            </template>

            <template x-if="!loading.home && restaurants.length === 0">
                <div class="empty">
                    <h3 class="empty__title">No restaurants match that</h3>
                    <p class="muted">Try a different word, or clear the filters to see everything.</p>
                    <button type="button" class="btn btn-dark" x-on:click="clearFilters()">Show all restaurants</button>
                </div>
            </template>

            <div class="rgrid" x-show="!loading.home && restaurants.length">
                <template x-for="(r, i) in restaurants" x-bind:key="r.id">
                    <a class="rcard" x-reveal="i" x-bind:class="{ 'rcard--closed': !r.is_open }" x-bind:href="'#/r/' + r.slug">
                        <div class="rcard__media" x-bind:data-n="cardImages(r).length">
                            <template x-for="(src, i) in cardImages(r)" x-bind:key="i"><img x-bind:src="img(src)" alt="" loading="lazy"></template>
                            <span class="rcard__fallback" x-show="!cardImages(r).length"><img x-bind:src="foodArt(r.cuisine, r.cuisine)" alt=""></span>
                            <span class="rcard__status" x-bind:class="r.is_open ? 'rcard__status--open' : 'rcard__status--closed'" x-text="r.is_open ? 'Open' : 'Closed'"></span>
                        </div>
                        <div class="rcard__body">
                            <span class="rcard__logo"><img x-show="r.logo" x-bind:src="img(r.logo)" alt=""><img x-show="!r.logo" x-bind:src="foodArt(r.cuisine, r.cuisine)" alt=""></span>
                            <div class="rcard__text">
                                <h3 class="rcard__name" x-text="r.name"></h3>
                                <p class="rcard__meta">
                                    <span x-text="r.cuisine"></span>
                                    <span class="rcard__rating" x-show="r.ratings_count > 0">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l3 6.9 7.5.7-5.7 5 1.7 7.4L12 18l-6.5 4 1.7-7.4-5.7-5 7.5-.7z"/></svg>
                                        <span x-text="Number(r.avg_rating).toFixed(1)"></span>
                                        <span class="muted" x-text="'(' + r.ratings_count + ')'"></span>
                                    </span>
                                    <span class="rcard__new" x-show="r.ratings_count === 0">New</span>
                                    <span class="rcard__dist" x-show="r.distance_km !== null && r.distance_km !== undefined" x-text="r.distance_km + ' km' + (etaFor(r) ? ', ' + etaFor(r) : ', too far to deliver')"></span>
                                </p>
                            </div>
                        </div>
                    </a>
                </template>
            </div>
        </section>
    </div>
</template>
