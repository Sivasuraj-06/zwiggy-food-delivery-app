<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'value' => 'integer',
            'min_order_paise' => 'integer',
            'max_discount_paise' => 'integer',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
        ];
    }
}
