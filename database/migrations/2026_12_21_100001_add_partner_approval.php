<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Partners (restaurants and couriers) apply and wait for an admin. Existing rows default to approved. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('approval_status', 12)->default('approved')->index()->after('is_active');
            $table->string('vehicle', 30)->nullable()->after('approval_status');
        });

        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('approval_status', 12)->default('approved')->index()->after('is_open');
            $table->string('address')->nullable()->after('cuisine');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', fn (Blueprint $t) => $t->dropColumn(['approval_status', 'address']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['approval_status', 'vehicle']));
    }
};
