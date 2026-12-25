<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class OutboxEvent extends Model
{
    use Prunable;

    protected $fillable = ['type', 'payload', 'attempts', 'available_at', 'locked_until', 'processed_at', 'failed_at', 'last_error'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'datetime',
            'locked_until' => 'datetime',
            'processed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** Not yet delivered and not parked. */
    public function scopeUndelivered(Builder $query): Builder
    {
        return $query->whereNull('processed_at')->whereNull('failed_at');
    }

    /** Undelivered rows whose backoff has elapsed and whose lease (if any) has expired. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->undelivered()
            ->where('available_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', now()));
    }

    /** Delivered rows are only an audit trail: keep a week, then `model:prune` (scheduled daily) removes them. */
    public function prunable(): Builder
    {
        return static::whereNotNull('processed_at')
            ->where('processed_at', '<', now()->subDays((int) config('zwiggy.outbox.retention_days')));
    }
}
