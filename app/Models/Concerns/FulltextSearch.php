<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * scopeSearch(): MySQL FULLTEXT (BOOLEAN MODE, prefix match) in production,
 * portable LIKE fallback elsewhere (SQLite in tests).
 *
 * Models using this trait declare `protected array $searchColumns` matching their FULLTEXT index.
 */
trait FulltextSearch
{
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        // Strip everything except letters/digits: no operators or wildcards can be injected.
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', (string) $term);
        $words = array_slice(preg_split('/\s+/', (string) $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);

        if ($words === []) {
            return $query;
        }

        $table = $this->getTable();
        $columns = array_map(fn (string $c) => $table.'.'.$c, $this->searchColumns);

        if (DB::connection()->getDriverName() === 'mysql') {
            $against = implode(' ', array_map(fn (string $w) => '+'.$w.'*', $words));

            return $query->whereRaw('MATCH('.implode(',', $columns).') AGAINST (? IN BOOLEAN MODE)', [$against]);
        }

        foreach ($words as $word) {
            $query->where(function (Builder $q) use ($columns, $word) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', '%'.$word.'%');
                }
            });
        }

        return $query;
    }
}
