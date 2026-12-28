<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Safety net: some databases recorded the earlier logo migration without having the column.
 * This adds it only when it is really missing, and does nothing otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('restaurants', 'logo')) {
            Schema::table('restaurants', fn (Blueprint $t) => $t->string('logo')->nullable()->after('image'));

            // `image` used to hold the logo; keep it as the logo so nothing disappears.
            DB::table('restaurants')->whereNotNull('image')->update(['logo' => DB::raw('image')]);
        }

        \App\Support\CatalogCache::bump();
    }

    public function down(): void
    {
        // Nothing to undo: the earlier migration owns the column.
    }
};
