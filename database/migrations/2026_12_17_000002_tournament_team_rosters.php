<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team Round-Robin — Phase 3. Per-category team roster: which players a team can
 * field in a given category. Populated by the special import; consumed by the
 * leader pair-builder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_team_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tournament_team_id', 'category_id', 'player_id'], 'ttp_unique');
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_team_players');
    }
};
