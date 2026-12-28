# Zwiggy API

A food-ordering backend in **Laravel 12 / PHP 8.4 / MySQL / Redis**, rebuilt from a small PHP CRUD project into a
production-style service: transactional order processing, server-side pricing, role-based access, payments with
verified webhooks, async jobs, caching, real-time tracking and an admin analytics layer.

> **Status:** the full test suite passes (146+ tests). CI (`.github/workflows/ci.yml`) runs it on SQLite and MySQL on
> every push. See [DEPLOY.md](DEPLOY.md) for the free GitHub and Render deployment.

## Quick start

```bash
./setup.sh zwiggy-api        # fresh Laravel 12 + Sanctum, then applies this overlay
cd zwiggy-api
# edit .env (DB creds; CACHE_STORE=file and QUEUE_CONNECTION=sync if you have no Redis yet)
php artisan migrate --seed
php artisan serve            # http://localhost:8000/api/v1
php artisan queue:work       # emails, invoices, refunds
php artisan schedule:work    # expires unpaid orders
php artisan test             # in-memory SQLite, no setup needed
```

Or with Docker: `cp .env.example .env && docker compose up --build`, then `docker compose exec app php artisan db:seed`.

Test accounts and login pages: see the table under "Test accounts" below (password `password`).
Coupons: `ZWIGGY10` (10% over Rs.500, the old banner made real), `FLAT50`.
API docs: import `openapi.yaml` into Swagger UI / Postman.

## Try the whole flow

```bash
B=http://localhost:8000/api/v1
TOKEN=$(curl -s $B/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"customer@zwiggy.test","password":"password"}' | jq -r .data.access_token)
H="Authorization: Bearer $TOKEN"

curl -s $B/restaurants | jq '.data[].name'
curl -s -X PUT $B/cart/items -H "$H" -H 'Content-Type: application/json' -d '{"menu_item_id":1,"quantity":2}' | jq .data.pricing
curl -s -X POST $B/orders -H "$H" -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-0001-abcd' \
  -d '{"address_id":1,"payment_method":"online","coupon_code":"ZWIGGY10"}' | jq .data.reference
curl -s -X POST $B/orders/1/payment -H "$H" | jq          # then:
php artisan payments:simulate-webhook ZW-XXXXXXXX          # signed payment.captured -> order becomes PLACED
php artisan delivery:simulate ZW-XXXXXXXX                  # walks it to DELIVERED with GPS pings
```

## Architecture

```
HTTP  ->  middleware (request-id, JSON, security headers, auth, role, verified, throttle)
      ->  FormRequest (validation)  ->  Controller (thin)  ->  Service (all business rules)  ->  Eloquent / DB
                                                         \->  Outbox row (same transaction) -> publisher -> Events/Jobs
```

| Concern | Where |
|---|---|
| Money is integer paise, prices computed only on the server | `PricingService`, `CouponService` |
| Atomic checkout, row locks, stock, idempotency | `OrderService::place` |
| Order lifecycle + who may do what + audit trail | `OrderStatus` enum, `OrderStateMachine` |
| Auth: short-lived tokens + rotating hashed refresh tokens | `AuthService` |
| Payments: provider interface, HMAC verification, dedup, refunds | `Services/Payments/*` |
| Reliable async: transactional outbox, at-least-once delivery, backoff, parking | `Services/Outbox/*`, `outbox:publish` |
| Async work: notifications, invoice, refunds (retry + backoff + dead letter) | `Jobs/*`, `Notifications/*`, `Listeners/*` |
| Payment reconciliation (lost webhooks, stuck refunds) | `PaymentReconciler`, `payments:reconcile` |
| Health, readiness and Prometheus metrics | `HealthController`, `MetricsController`, `Support/Metrics` |
| Caching with version-stamp invalidation | `CatalogCache` |
| Error envelope, request IDs, security headers, JSON logs | `ApiErrors`, `Http/Middleware/*`, `AppServiceProvider` |

## Design decisions worth explaining in an interview

1. **Never trust the client for money.** The original app posted `totalCost`/`finalCost` from the browser. Now the
   client sends only item ids and a coupon code; every figure is derived from the database (`PricingService`).
2. **One transaction for checkout.** Order, items, stock decrement, coupon use, audit row and cart clearing commit
   together. Menu rows are locked in id order (`SELECT ... FOR UPDATE`) so two customers can't buy the last item and
   deadlocks are avoided.
3. **Idempotency.** `POST /orders` needs an `Idempotency-Key`. A pre-check plus a `UNIQUE(user_id, idempotency_key)`
   index handle both sequential retries and a true race.
4. **State machine as the single door.** Every status change takes a row lock, validates the edge against
   `OrderStatus::next()`, checks the actor's role, applies side effects (restock, coupon release, refund) and writes
   `order_status_histories`.
5. **Payments are asynchronous and hostile-input safe.** Webhooks are verified by HMAC over the *raw* body,
   deduplicated by event id in the same transaction that processes them, amount-checked, and handle "paid after
   cancelled" by refunding automatically. Refunds are queued with backoff and are idempotent.
6. **Refresh-token rotation with reuse detection.** Tokens are stored as SHA-256, single use; replaying a spent one
   revokes every session of that user.
7. **No enumeration, no escalation.** Identical login errors for unknown user / bad password, forgot-password always
   returns 200, `role` is not mass-assignable, cross-tenant resources return 404/403.
8. **Cache invalidation without tags.** A version counter in the key; any catalog write bumps it, so file/array/Redis
   stores all work. `X-Cache: HIT|MISS` makes it demonstrable.
9. **Transactional outbox.** Side effects (notify the customer, request a refund) used to be fired *after* commit, so a
   crash in that window lost them forever, and a nested transaction could fire them *before* the outer commit. Now each
   one is written to `outbox_events` inside the business transaction. It commits or rolls back with the order, is
   published right after commit, and a scheduled sweep delivers anything missed. Delivery is at-least-once: rows are
   claimed with an atomic lease (no long transactions, no `SKIP LOCKED` needed), retried with exponential backoff and
   parked after `OUTBOX_MAX_ATTEMPTS` so a poison event cannot block the queue.
10. **Reconciliation instead of trusting webhooks.** Providers retry and then give up, and servers go down. Every two
   minutes `payments:reconcile` asks the provider about payments still pending after a grace period and repairs
   them through the same idempotent path a webhook uses (amount check and paid-after-cancel refund included). It also
   re-requests refunds stuck in `REFUND_PENDING`. Try it: `payments:simulate-webhook ZW-... --lost`, then
   `payments:reconcile`.
11. **Observability.** `GET /api/v1/health` is a readiness probe (503 only if the database or cache is down; a parked
   outbox event reports `degraded`). `GET /api/v1/metrics` is Prometheus text: request counts by status class, a latency
   histogram, orders by status, outbox backlog and pending payments (token-protected in production via `METRICS_TOKEN`).
12. **Portable SQL where it matters.** FULLTEXT on MySQL with a LIKE fallback; window functions (`DENSE_RANK`,
   running `SUM() OVER`) for analytics; CSV export streams in chunks and neutralises formula injection.

## Nearby restaurants and live delivery map

- **Near me.** The home page asks the browser for a location (only when the customer taps *Near me*). The API then accepts `lat`, `lng`, `radius_km` and `sort=distance` on `GET /restaurants`. Distance is computed with the haversine formula in PHP (a bounding box narrows the rows in SQL first), so it works on MySQL and SQLite alike. Each result carries `distance_km`; the card shows it with a rough ETA.
- **Delivery map.** The order page shows a Leaflet map (self-hosted in `public/vendor/leaflet`, OpenStreetMap tiles) with the restaurant, the customer's pinned address and the courier. `GET /orders/{id}/tracking` returns the coordinates plus `courier_distance_km` and `courier_minutes_away`.
- **Pinning an address.** The checkout address form has *Pin my current location*; the point is stored on the address.
- **Demo ride.** On the courier page, *Demo: simulate the ride* walks the courier from the restaurant to the customer, so the live map can be shown without moving.
- **Address to map pin.** A new restaurant application, a restaurant address change and every customer address are placed on the map automatically from their address text (`App\Services\Geocoder`, OpenStreetMap Nominatim, cached, never blocks saving). A GPS pin overrides it. Set `GEOCODER_ENABLED=false` to turn it off, or `GEOCODER_URL` to use your own geocoder. The public Nominatim server is for light use only.
- Seeded restaurants have coordinates spread around Vellore. Real restaurants without coordinates simply show no distance.

## Image sizes

| Image | Ratio | Recommended | Minimum | Notes |
|---|---|---|---|---|
| Dish photo | 4:3 | 1200 x 900 px | 800 x 600 | Cropped from the centre, stored at up to 1200 px wide |
| Restaurant logo | 1:1 | 500 x 500 px | 200 x 200 | Shown as a circle or rounded square, so keep the mark in the middle |
| Cover | 3:1 | 1500 x 500 px | 900 x 300 | Cards crop it, so keep the subject in the middle half |

JPG, PNG or WebP, up to 8 MB. The server re-encodes every upload, fixes phone rotation and crops to the ratio above, so a wrong-shaped photo still displays properly.

## Honest limitations (good to know before someone asks)

- Rate limiting uses Laravel's fixed-window limiter on the cache store (Redis in Docker), not a token bucket.
- Catalog caches expire after 2 minutes (`ZWIGGY_CATALOG_CACHE_TTL`), so a sell-out may show as in stock briefly;
  checkout always re-validates against live stock.
- The SSE endpoint holds a PHP worker per connection; for scale use Octane/Reverb or a dedicated gateway.
- Invoices are HTML; add `barryvdh/laravel-dompdf` for PDF.
- `Idempotency-Key` replays return the original order without comparing the request body.
- FULLTEXT search tests are skipped on MySQL because InnoDB only indexes committed rows (RefreshDatabase never commits).
- Razorpay integration (including the reconciliation lookup) is written against its documented REST API but only the simulated gateway is exercised by tests.
- Outbox delivery is at-least-once: after a crash between handling and marking a row, a notification can be sent twice. Refunds are idempotent, so money is safe.
- Request metrics live in the cache store: exact with Redis, approximate under heavy concurrency with the file store. Latency is not broken down per route.
- The outbox is a table polled by the app, not a message broker. That is the right size here; at larger scale, ship the rows to Kafka/SQS with the same pattern.

## Resume bullets

- Built a food-delivery backend in Laravel 12 (REST, OpenAPI) with Sanctum + rotating refresh tokens, RBAC for
  customer / owner / courier / admin, and replay-attack detection.
- Implemented transactional checkout with row-level locking, server-side pricing and idempotency keys, preventing
  overselling and duplicate orders under concurrency.
- Designed an order state machine with audited transitions, auto-cancellation of unpaid orders, and automatic refunds.
- Integrated payments through a gateway abstraction (Razorpay + simulator) with HMAC-verified, deduplicated webhooks.
- Guaranteed post-commit side effects with a transactional outbox (at-least-once, backoff, parking) and added a payment reconciliation job that repairs lost webhooks and stuck refunds.
- Added a readiness probe and Prometheus metrics (latency histogram, order and outbox gauges).
- Added Redis caching with version-based invalidation, queued jobs with retry/backoff, SSE live tracking, FULLTEXT search,
  and SQL window-function analytics; Dockerised with CI on SQLite and MySQL.

## Load and concurrency testing

See [`load/README.md`](load/README.md): k6 scripts (read traffic, checkout traffic, a 50-buyers-for-5-units oversell race),
`load:prepare` / `load:verify` invariant checks, bulk data generation and an `EXPLAIN` report for index tuning.

## Next steps

Deployment with a public URL, then a frontend that replaces the legacy `index.html`/`order.php` pages.


## Going live checklist

### 1. Real email (verification, password reset, order updates)
Set the SMTP block in `.env` (see the comments in `.env.example`), then `php artisan config:clear`.
`APP_URL` must be exactly the address you open in the browser (for example `http://127.0.0.1:8000`),
because verification links are signed for that host. Until mail is configured you can verify an account by hand:

    php artisan user:verify someone@example.com

### 2. Real payments (Razorpay)
1. Create a free Razorpay account and copy the **Test mode** key id and secret (Dashboard, Account & Settings, API keys).
2. In `.env`: `PAYMENT_DRIVER=razorpay`, `RAZORPAY_KEY_ID=rzp_test_...`, `RAZORPAY_KEY_SECRET=...`, then `php artisan config:clear`.
3. `php artisan payments:check` creates a 1 rupee test order with Razorpay and tells you if the keys work.
4. Orders paid online now open the Razorpay checkout widget. Test cards and UPI ids are in Razorpay's docs.
5. Webhooks (optional locally, required in production): add `https://<your-host>/api/v1/webhooks/payments` in the Razorpay
   dashboard with the events `payment.captured`, `payment.failed` and `refund.processed`, and put the secret you chose in
   `RAZORPAY_WEBHOOK_SECRET`. If a webhook is lost, `payments:reconcile` (scheduled every 2 minutes) repairs the order.
6. The simulated gateway refuses to start when `APP_ENV=production`.

### 3. Remove load-test data
`php artisan load:cleanup` deletes "Load Test Kitchen", the `loadtestN@zwiggy.test` users and every order they placed.

### 4. Keep the scheduler running
Outbox publishing, payment reconciliation and cleanup jobs run from the scheduler: `php artisan schedule:work` locally,
or a cron entry `* * * * * php /path/to/artisan schedule:run` on a server.

### 5. Run it properly (important for speed)
`php artisan serve` handles one request at a time, so a single slow request (an email, a payment call) freezes the
whole site. Use the bundled script instead:

    chmod +x dev.sh      # once
    ./dev.sh

It starts the web server with 4 workers, a queue worker (emails and refunds run in the background) and the scheduler.
In `.env` set `QUEUE_CONNECTION=database`. The order page refreshes itself by polling every few seconds, so no
long-lived connection is needed.

### Test accounts and login pages (password `password`)
Every role has its own login page, and the server enforces it: a restaurant account cannot sign in through the
customer page (or the other way round). Registration is for customers only. Create or repair the partner accounts any
time with `php artisan staff:provision` (also run by `db:seed`; refuses to run in production).

| Role | Login page | Email | Screen |
|---|---|---|---|
| Customer | `#/login` | `customer@zwiggy.test` (or register) | Order food |
| Owner, Italian Den | `#/restaurant/login` | `italian-den@zwiggy.test` | Kitchen for that restaurant only |
| Owner, Mexicano | `#/restaurant/login` | `mexicano@zwiggy.test` | Kitchen for that restaurant only |
| Owner, Sushi Soul | `#/restaurant/login` | `sushi-soul@zwiggy.test` | Kitchen for that restaurant only |
| Owner, Indian Nation | `#/restaurant/login` | `indian-nation@zwiggy.test` | Kitchen for that restaurant only |
| Courier | `#/delivery/login` | `delivery@`, `courier1@`, `courier2@`, `courier3@zwiggy.test` | Deliveries |
| Admin | `#/admin/login` (not linked from the site) | `admin@zwiggy.test` | Dashboard: sales, top restaurants, team, CSV export |

A new restaurant gets its own owner login `<slug>@zwiggy.test` the next time `staff:provision` runs. A restaurant owned by a
real (non-`@zwiggy.test`) account is never touched.


### Partner sign-up and approval
- Restaurants apply at `#/partner/restaurant` and delivery partners at `#/partner/delivery` (linked from their login pages).
  Applying creates a **pending** owner or courier. Nobody can choose a role or skip review.
- A pending or rejected partner cannot log in (`ACCOUNT_PENDING` / `ACCOUNT_REJECTED`, shown only after the correct password).
- Admins review applications on the dashboard (`GET /admin/applications`, `POST /admin/applications/{restaurants|couriers}/{id}/{approve|reject}`).
  Approving a restaurant makes it visible and open; the applicant gets an email either way.
- Pending or rejected restaurants never appear in listings or search and cannot receive orders.
- An approved owner who adds another restaurant starts pending again. Owners manage dishes (add, edit price and stock, remove, sold out) from Kitchen > Menu.
- Run `php artisan migrate` after updating: it adds `approval_status` to users and restaurants (existing rows stay approved).


### Pictures and money
- **Uploads.** Owners add dish photos (Kitchen > Menu) and a logo and cover photo (Kitchen > Restaurant). New restaurants can attach a logo when they apply.
  Pictures are validated, re-encoded and resized on the server, then saved under `public/uploads/` (git-ignored). Old pictures are deleted when replaced.
  On a real host, put `public/uploads` on persistent storage (or switch `ImageStore` to an S3 disk).
- **Existing restaurants.** `php artisan migrate` moves the old restaurant `image` into the new `logo` column, so cards can show real dish photos.
- **Money.** The database and API keep integer paise (no rounding errors). Everything a person sees is rupees: menu, bills, emails, invoices, CSV export, the admin dashboard and the Razorpay checkout (INR).
