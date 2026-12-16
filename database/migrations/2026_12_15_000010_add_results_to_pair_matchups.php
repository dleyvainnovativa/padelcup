<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Results per pair matchup (Phase 4). Sets decide the winner; games are the
 * tiebreaker for standings. reported_at marks a captured result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pair_matchups', function (Blueprint $table) {
            $table->unsignedTinyInteger('home_sets')->nullable();
            $table->unsignedTinyInteger('away_sets')->nullable();
            $table->unsignedSmallInteger('home_games')->nullable();
            $table->unsignedSmallInteger('away_games')->nullable();
            $table->timestamp('reported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pair_matchups', function (Blueprint $table) {
            $table->dropColumn(['home_sets', 'away_sets', 'home_games', 'away_games', 'reported_at']);
        });
    }
};
