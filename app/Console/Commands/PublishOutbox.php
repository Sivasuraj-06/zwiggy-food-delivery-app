<?php

namespace App\Console\Commands;

use App\Services\Outbox\OutboxPublisher;
use Illuminate\Console\Command;

class PublishOutbox extends Command
{
    protected $signature = 'outbox:publish {--limit=200 : Maximum rows to attempt in this run}';

    protected $description = 'Deliver pending outbox events (the safety net for events whose after-commit publish was lost).';

    public function handle(OutboxPublisher $publisher): int
    {
        $stats = $publisher->publish((int) $this->option('limit'));
        $backlog = $publisher->backlog();

        $this->info("Published {$stats['published']}, retrying {$stats['retrying']}, parked {$stats['parked']}.");

        if ($backlog['parked'] > 0) {
            $this->warn("{$backlog['parked']} event(s) are parked after too many failures: see outbox_events.last_error.");
        }

        return self::SUCCESS;
    }
}
