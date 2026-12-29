<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team *player* format — Phase 5. The Phase 3a `tournament_player_availability`
 * table is retired: leader-entered availability now writes to the existing
 * `player_availabilities` store (keyed by normalized name), which the
 * SchedulingService already honors (off days + from/until windows). This makes
 * team-player scheduling availability-aware with no scheduler change and a
 * single source of truth for a person's tournament calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tournament_player_availability');
    }

    public function down(): void
    {
        if (! Schema::hasTable('tournament_player_availability')) {
            Schema::create('tournament_player_availability', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tournament_team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('player_id')->constrained()->cascadeOnDelete();
                $table->date('day');
                $table->boolean('unavailable')->default(false);
                $table->time('earliest_time')->nullable();
                $table->time('latest_time')->nullable();
                $table->timestamps();
                $table->unique(['tournament_id', 'player_id', 'day'], 'tpa_unique');
                $table->index(['tournament_team_id', 'day']);
            });
        }
    }
};
