<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team *player* format — Phase 2 data model.
 *
 * Redesign of the team event (see roadmap-2026-12-22-team-player-format.md):
 * a category now fields J PLAYERS per team (not P fixed pairs), and its points
 * come from a per-category SCHEDULE of tiers — each tier = a point value + how
 * many matches each player plays at that value. Additive and idempotent:
 *   - categories gains `trr_players_per_team` (J). The old
 *     `trr_pairs_per_team` / `trr_matches_per_pair` columns are left in place
 *     (now dead; removed in Phase 4 once the old draw service is retired) so the
 *     interim never references a dropped column.
 *   - `category_point_tiers` holds the schedule (quantity + nominal value).
 *   - tournaments gains `team_points_from_windows` — the OPTIONAL flag that
 *     switches a match's point VALUE from the tier nominal to the time-window
 *     resolution (kept from the old Phase 5). Quantity always comes from tiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'trr_players_per_team')) {
                $table->unsignedSmallInteger('trr_players_per_team')->nullable()->after('max_pairs');
            }
        });

        if (! Schema::hasTable('category_point_tiers')) {
            Schema::create('category_point_tiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('points');              // nominal value of a match in this tier
                $table->unsignedSmallInteger('matches_per_player');  // how many such matches each eligible player plays
                $table->string('label')->nullable();                 // optional manager label
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['category_id', 'points']); // one bucket per point value
                $table->index('category_id');
            });
        }

        Schema::table('tournaments', function (Blueprint $table) {
            if (! Schema::hasColumn('tournaments', 'team_points_from_windows')) {
                $table->boolean('team_points_from_windows')->default(false)->after('team_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            if (Schema::hasColumn('tournaments', 'team_points_from_windows')) {
                $table->dropColumn('team_points_from_windows');
            }
        });

        Schema::dropIfExists('category_point_tiers');

        Schema::table('categories', function (Blueprint $table) {
            if (Schema::hasColumn('categories', 'trr_players_per_team')) {
                $table->dropColumn('trr_players_per_team');
            }
        });
    }
};
