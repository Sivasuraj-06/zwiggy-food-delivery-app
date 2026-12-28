<?php

use Illuminate\Support\Facades\Schedule;

// Cancel online orders nobody paid for (restores stock + coupons). Run `php artisan schedule:work` or cron.
Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();

// Mail and refunds go through the queue so they never slow a request. A dedicated worker (dev.sh / supervisor) is
// best; this keeps the queue moving even when only the scheduler is running.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();

// Housekeeping: Sanctum access tokens and spent refresh tokens.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();

// Reliability sweeps: deliver outbox rows whose fast-path publish was lost; repair payments whose webhook never came.
Schedule::command('outbox:publish')->everyMinute()->withoutOverlapping();
Schedule::command('payments:reconcile')->everyTwoMinutes()->withoutOverlapping();
