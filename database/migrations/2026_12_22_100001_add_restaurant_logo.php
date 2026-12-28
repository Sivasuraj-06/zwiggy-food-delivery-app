<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** `image` stays the cover photo; `logo` is the restaurant's mark. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', fn (Blueprint $t) => $t->string('logo')->nullable()->after('image'));

        // Until now `image` held the restaurant's logo. Move it, so `image` can be a real cover photo.
        DB::table('restaurants')->whereNull('logo')->whereNotNull('image')->update(['logo' => DB::raw('image'), 'image' => null]);
    }

    public function down(): void
    {
        DB::table('restaurants')->whereNull('image')->whereNotNull('logo')->update(['image' => DB::raw('logo')]);
        Schema::table('restaurants', fn (Blueprint $t) => $t->dropColumn('logo'));
    }
};
