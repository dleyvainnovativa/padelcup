<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team *player* format — Phase 3a. Two leader-portal concerns:
 *
 *  - `team_player_point_tiers`: per-player tier ELIGIBILITY. A pivot on a roster
 *    entry (tournament_team_players = team × category × player) to the category's
 *    point tiers. A roster entry with NO rows means "eligible for every tier"
 *    (the safe default — a rostered player always plays). Rows present = exactly
 *    those tiers.
 *
 *  - `tournament_player_availability`: a player's day availability for the
 *    tournament (team-independent calendar), mirroring the league's
 *    jornada_availabilities shape (unavailable / earliest / latest per day). Fed
 *    to the availability-aware scheduler in Phase 5.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('team_player_point_tiers')) {
            Schema::create('team_player_point_tiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tournament_team_player_id')
                    ->constrained('tournament_team_players')->cascadeOnDelete();
                $table->foreignId('category_point_tier_id')
                    ->constrained('category_point_tiers')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['tournament_team_player_id', 'category_point_tier_id'], 'tppt_unique');
                $table->index('category_point_tier_id');
            });
        }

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

                // A player's calendar is per tournament+day, not per team.
                $table->unique(['tournament_id', 'player_id', 'day'], 'tpa_unique');
                $table->index(['tournament_team_id', 'day']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_player_availability');
        Schema::dropIfExists('team_player_point_tiers');
    }
};
