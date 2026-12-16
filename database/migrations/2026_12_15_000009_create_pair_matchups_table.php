<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pair matchups — pair-vs-pair within a team fixture, formed by the manager
 * using the leaders' category labels. This row IS the scheduled match: the
 * league scheduler stamps day/time/court on it, and Phase 4 adds the result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pair_matchups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_fixture_id')->constrained('team_fixtures')->cascadeOnDelete();
            $table->foreignId('jornada_id')->constrained('jornadas')->cascadeOnDelete(); // denormalized for queries
            $table->string('category_label', 80)->nullable();
            $table->foreignId('home_pair_id')->constrained('league_pairs')->cascadeOnDelete();
            $table->foreignId('away_pair_id')->nullable()->constrained('league_pairs')->nullOnDelete();
            // Scheduling (filled by the league scheduler).
            $table->date('scheduled_day')->nullable();
            $table->time('start_time')->nullable();
            $table->unsignedSmallInteger('court')->nullable();
            $table->timestamps();

            $table->index(['jornada_id', 'scheduled_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pair_matchups');
    }
};
