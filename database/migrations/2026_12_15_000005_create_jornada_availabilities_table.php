<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-jornada player availability — mirrors player_availabilities so Phase 3 can
 * feed the scheduler with the same [normalized_name => [day => from/until]] map.
 * Keyed by normalized_name (matches Player::normalize), scoped to a jornada.
 *   - unavailable=true     → off that day
 *   - earliest_time set    → available from that time (latest_time optional end)
 *   - no row for a day      → unrestricted (fully available)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jornada_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_id')->constrained('jornadas')->cascadeOnDelete();
            $table->string('normalized_name');
            $table->date('day');
            $table->boolean('unavailable')->default(false);
            $table->time('earliest_time')->nullable();
            $table->time('latest_time')->nullable();
            $table->timestamps();

            $table->unique(['jornada_id', 'normalized_name', 'day'], 'jornada_avail_unique');
            $table->index(['jornada_id', 'normalized_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jornada_availabilities');
    }
};
