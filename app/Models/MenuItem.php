<?php

namespace App\Models;

use App\Models\Concerns\FulltextSearch;
use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use FulltextSearch, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected array $searchColumns = ['name', 'description'];

    protected function casts(): array
    {
        return [
            'price_paise' => 'integer',
            'is_available' => 'boolean',
            'stock' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => CatalogCache::bump());
        static::deleted(fn () => CatalogCache::bump());
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function canFulfil(int $quantity): bool
    {
        return $this->is_available && ($this->stock === null || $this->stock >= $quantity);
    }
}
