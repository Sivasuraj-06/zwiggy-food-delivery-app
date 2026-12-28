<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional outbox: a row is written in the SAME transaction as the business change, so "order committed"
 * and "event will be published" can never disagree. A publisher delivers rows at-least-once afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60);
            $table->json('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');                  // next time this row may be attempted (backoff)
            $table->timestamp('locked_until')->nullable();      // lease held by the publisher that claimed the row
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();         // parked after too many attempts: needs a human
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['processed_at', 'failed_at', 'available_at'], 'outbox_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
