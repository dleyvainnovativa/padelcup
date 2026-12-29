<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team *player* format — Phase 4. Fixtures carry the tier they belong to, and the
 * dead fixed-pair category columns are retired now that the new draw service and
 * the reworked importer no longer touch them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_matches', function (Blueprint $table) {
            if (! Schema::hasColumn('game_matches', 'point_tier_id')) {
                $table->foreignId('point_tier_id')->nullable()->after('team_points')
                    ->constrained('category_point_tiers')->nullOnDelete();
            }
        });

        // Retire the dead fixed-pair columns (unused since Phases 3b + 4).
        Schema::table('categories', function (Blueprint $table) {
            foreach (['trr_pairs_per_team', 'trr_matches_per_pair'] as $col) {
                if (Schema::hasColumn('categories', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'trr_pairs_per_team')) {
                $table->unsignedSmallInteger('trr_pairs_per_team')->nullable()->after('max_pairs');
            }
            if (! Schema::hasColumn('categories', 'trr_matches_per_pair')) {
                $table->unsignedSmallInteger('trr_matches_per_pair')->nullable()->after('trr_pairs_per_team');
            }
        });

        Schema::table('game_matches', function (Blueprint $table) {
            if (Schema::hasColumn('game_matches', 'point_tier_id')) {
                $table->dropConstrainedForeignId('point_tier_id');
            }
        });
    }
};
