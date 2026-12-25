# Load & concurrency testing

Goal: replace "I think it's fast and safe" with numbers and proof.

## 0. Prerequisites

```bash
brew install k6                       # https://k6.io/docs/get-started/installation/
```

`.env` for load runs only (the defaults are deliberately strict: 120 requests/min per client):

```
ZWIGGY_RATE_LIMIT_API=1000000
ZWIGGY_RATE_LIMIT_ORDERS=1000000
APP_DEBUG=false
LOG_LEVEL=warning
```
Then `php artisan config:clear`.

**Run a real server.** `php artisan serve` is single-process by default, which makes results meaningless and serialises the race test.
Use either `PHP_CLI_SERVER_WORKERS=8 php artisan serve` (quick) or `docker compose up --build` (nginx + php-fpm + MySQL + Redis; this is what you should quote numbers from).
For Redis-backed numbers set `CACHE_STORE=redis`.

## 1. Concurrency proof: nobody can buy the last unit twice

```bash
php artisan load:prepare --users=50 --stock=5     # 50 customers fight over 5 units
k6 run -e BASE=http://localhost:8000/api/v1 load/oversell.js
php artisan load:verify
```
Expect: `orders_created` = 5, `orders_rejected_out_of_stock` = 45, and `load:verify` printing `ALL INVARIANTS HOLD`
(no oversell, stock ledger balances, totals consistent, no duplicate idempotency keys).
Run it 3 to 5 times (re-run `load:prepare` between runs). Always exactly 5 is the evidence for the row-locking design.

## 2. Throughput and latency

```bash
php artisan load:prepare --users=50
k6 run -e BASE=http://localhost:8000/api/v1 load/catalog.js      # read-heavy, cache effectiveness
k6 run -e BASE=http://localhost:8000/api/v1 load/checkout.js     # write path: cart + transactional checkout
php artisan load:verify                                          # invariants still hold after the write load
```
Record from k6's summary: `http_reqs` (requests/sec), `http_req_duration p(95)`, `http_req_failed`, and `cache_hit_rate`.

## 3. Index decisions backed by EXPLAIN (MySQL)

```bash
php artisan load:bulk-orders 50000          # realistic volume; undo with --purge
php artisan db:explain-report > explain-before.txt
# add or change an index in a new migration, migrate, then:
php artisan db:explain-report > explain-after.txt
```
Compare `type` (ALL = full scan), `key` and `rows` per query. Then re-time the admin analytics endpoints.
A line like "analytics summary: 50k orders, full scan examining ~50,000 rows to an index range examining ~3,000, 420 ms to 35 ms" is the resume gold.

## 4. Results (fill in from your runs)

| Scenario | Setup | Requests/sec | p95 latency | Errors |
|---|---|---|---|---|
| catalog.js | docker compose, 100 VUs | | | |
| checkout.js | docker compose, 40 VUs | | | |
| oversell.js | 50 users, stock 5 | n/a | n/a | created = 5 / 5 expected |
| analytics summary | 50k orders, before index | | | |
| analytics summary | 50k orders, after index | | | |

Resume bullet template: *"Load-tested with k6: sustained N req/s at p95 < X ms on the checkout path, proved zero oversell
under 50 concurrent buyers for 5 units across 5 runs, and cut analytics query time from A ms to B ms with a covering index."*
