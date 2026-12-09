<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Make a ranking system able to act as one SEASON of a circuit.
 *   circuit_id         — parent circuit (null = standalone ranking, as before).
 *   season_label       — free text shown in the switcher ("2026", "Primavera 2026").
 *   is_default_season  — the season the public circuit page opens on. At most one
 *                        true per circuit (enforced in CircuitController).
 * The ledger (ranking_points) and the tournament pivot are untouched — a season
 * keeps its own points exactly as any ranking system does today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->foreignId('circuit_id')->nullable()->after('id')
                ->constrained('circuits')->nullOnDelete();
            $table->string('season_label', 80)->nullable()->after('owner_label');
            $table->boolean('is_default_season')->default(false)->after('season_label');
        });
    }

    public function down(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->dropConstrainedForeignId('circuit_id');
            $table->dropColumn(['season_label', 'is_default_season']);
        });
    }
};
