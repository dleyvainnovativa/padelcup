<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * League pairs — Phase 2. Pairs are built by the team leader PER JORNADA (they
 * can change each round) with a free-text category label. Phase 3 matches these
 * across teams into fixtures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('league_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_id')->constrained('jornadas')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('player1_id')->constrained('players')->cascadeOnDelete();
            $table->foreignId('player2_id')->nullable()->constrained('players')->nullOnDelete();
            $table->string('category_label', 80)->nullable();
            $table->timestamps();

            $table->index(['jornada_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_pairs');
    }
};
