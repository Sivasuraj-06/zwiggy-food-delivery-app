<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 60)->default('Main');
            $table->unsignedInteger('price_paise');
            $table->string('image')->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('stock')->nullable();   // null = unlimited
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'is_available']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE menu_items ADD FULLTEXT menu_items_fulltext (name, description)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
