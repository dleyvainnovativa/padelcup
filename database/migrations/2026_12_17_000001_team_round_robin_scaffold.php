<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team Round-Robin — Phase 2 scaffold.
 *
 * A "team event" tournament groups its pairs into teams; a category can use the
 * team round-robin format with P pairs per team and M matches per pair. Normal
 * tournaments are untouched (team_mode defaults false; the new columns are
 * nullable and only read for the new format).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->boolean('team_mode')->default(false)->after('phase');
        });

        Schema::create('tournament_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('region')->nullable();
            $table->string('leader_name')->nullable();
            $table->string('leader_email')->nullable();
            $table->string('leader_phone')->nullable();
            $table->string('leader_token', 64)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tournament_id', 'is_active']);
        });

        Schema::table('pairs', function (Blueprint $table) {
            // Which team this pair belongs to (team events only; set by the
            // leader pair-builder in Phase 3). Nullable for all normal pairs.
            $table->foreignId('tournament_team_id')->nullable()->after('category_id')
                ->constrained('tournament_teams')->nullOnDelete();
        });

        Schema::table('categories', function (Blueprint $table) {
            // Team round-robin config (per category). Null unless format is team_round_robin.
            $table->unsignedSmallInteger('trr_pairs_per_team')->nullable()->after('max_pairs');
            $table->unsignedSmallInteger('trr_matches_per_pair')->nullable()->after('trr_pairs_per_team');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['trr_pairs_per_team', 'trr_matches_per_pair']);
        });

        Schema::table('pairs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tournament_team_id');
        });

        Schema::dropIfExists('tournament_teams');

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('team_mode');
        });
    }
};
