#!/usr/bin/env bash
# One command for local development: web server with several workers, queue worker (mail, refunds), scheduler.
#   ./dev.sh            then open http://127.0.0.1:8000
# Why: `php artisan serve` handles ONE request at a time, so one slow request (sending an email, calling the
# payment provider) freezes the whole site. Four workers plus a separate queue worker keep it responsive.
set -e
cd "$(dirname "$0")"

export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

php artisan config:clear >/dev/null

if ! grep -qE '^QUEUE_CONNECTION=(database|redis)' .env 2>/dev/null; then
  echo "WARNING: QUEUE_CONNECTION is not 'database' or 'redis' in .env. With 'sync', emails and refunds run inside"
  echo "         the request and make it slow. Set QUEUE_CONNECTION=database and run this script again."
fi

trap 'kill 0' EXIT INT TERM

php artisan queue:work --sleep=1 --tries=3 --timeout=60 &
php artisan schedule:work &

echo "Zwiggy on http://${HOST}:${PORT}  (${PHP_CLI_SERVER_WORKERS} workers, queue worker and scheduler running)"
# The router script loads index.php from the working directory, so start inside public/.
cd public
php -S "${HOST}:${PORT}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
