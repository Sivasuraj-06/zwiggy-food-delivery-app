<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class RefreshToken extends Model
{
    use Prunable;

    protected $guarded = ['id'];

    /** Picked up by the scheduled `model:prune`: expired tokens are deleted after a week's grace. */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDays(7));
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
