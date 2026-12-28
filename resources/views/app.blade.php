<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Zwiggy: food from restaurants near you</title>
    <meta name="description" content="Order from local restaurants, pay on delivery or online, and follow your order live.">
    <meta name="theme-color" content="#f1f4f0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/logo.svg') }}">
    <link rel="preload" href="{{ asset('fonts/nunito-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    <script src="{{ asset('js/fx.js') }}?v={{ @filemtime(public_path('js/fx.js')) }}" defer></script>
    <script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) }}" defer></script>
    <script src="{{ asset('js/alpine.min.js') }}" defer></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<div x-data="zwiggy" x-on:keydown.escape.window="closeOverlays()">
    @include('partials.header')

    <main id="main" class="wrap page" tabindex="-1">
        @include('partials.home')
        @include('partials.restaurant')
        @include('partials.checkout')
        @include('partials.orders')
        @include('partials.order')
        @include('partials.auth')
        @include('partials.kitchen')
        @include('partials.courier')
        @include('partials.admin')
        @include('partials.apply')
        @include('partials.profile')

        <template x-if="route.name === 'verified'">
            <div class="empty">
                <h1 class="empty__title">Your email is verified</h1>
                <p class="muted">You can place orders now.</p>
                <a class="btn btn-primary" href="#/">See restaurants</a>
            </div>
        </template>

        <template x-if="route.name === 'notfound'">
            <div class="empty">
                <h1 class="empty__title">That page doesn't exist</h1>
                <p class="muted">The link may be old. Start from the list of restaurants.</p>
                <a class="btn btn-dark" href="#/">See restaurants</a>
            </div>
        </template>
    </main>

    @include('partials.overlays')

    <footer class="site-footer">
        <div class="wrap">
            <p class="site-footer__word" aria-hidden="true">Zwiggy</p>
            <div class="site-footer__row">
                <span>Hot food, fast. Made for hungry people.</span>
                <span>&copy; {{ date('Y') }} Zwiggy</span>
            </div>
        </div>
    </footer>
</div>
</body>
</html>
