<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team Round-Robin — Phase 5. Per-tournament time windows that set how many
 * points a match is worth by when it is scheduled, and the frozen point value
 * stored on each team-RR match at confirmation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_point_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');   // 0=Sun … 6=Sat (Carbon dayOfWeek)
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('points');
            $table->timestamps();

            $table->index(['tournament_id', 'weekday']);
        });

        Schema::table('game_matches', function (Blueprint $table) {
            // Points this match is worth, frozen at confirmation (team-RR only).
            $table->unsignedSmallInteger('team_points')->nullable()->after('winner_pair_id');
        });
    }

    public function down(): void
    {
        Schema::table('game_matches', function (Blueprint $table) {
            $table->dropColumn('team_points');
        });
        Schema::dropIfExists('tournament_point_windows');
    }
};
