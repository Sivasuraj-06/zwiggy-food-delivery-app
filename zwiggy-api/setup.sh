#!/usr/bin/env bash
# Builds the Zwiggy API: fresh Laravel 12 skeleton + Sanctum + this overlay.
# Usage: ./setup.sh [target-dir]      (needs PHP 8.2+, Composer, and network access to Packagist)
set -euo pipefail

TARGET="${1:-zwiggy-api}"
HERE="$(cd "$(dirname "$0")" && pwd)"

composer create-project laravel/laravel "$TARGET" --prefer-dist --no-interaction
cd "$TARGET"

composer require laravel/sanctum --no-interaction
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider" --force

# Lay the overlay over the skeleton (overwrites bootstrap/app.php, UserFactory, phpunit.xml, AppServiceProvider...).
cp -R "$HERE"/. ./
rm -f setup.sh tests/Feature/ExampleTest.php tests/Unit/ExampleTest.php

cp .env.example .env
php artisan key:generate

cat <<MSG

Done. Next steps:
  1. Edit .env (DB credentials; set CACHE_STORE=file and QUEUE_CONNECTION=sync if you have no Redis yet)
  2. php artisan migrate --seed
  3. php artisan serve              (API at http://localhost:8000/api/v1)
  4. php artisan queue:work         (in another terminal: emails, invoices, refunds)
  5. php artisan schedule:work      (in another terminal: expires unpaid orders)
  6. php artisan test               (runs against in-memory SQLite, no setup needed)
MSG
