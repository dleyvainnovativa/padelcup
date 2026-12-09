<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-season public info sections, shown on the circuit / ranking public page.
 * Each season (a ranking system) carries its own copy — the circuit holds none.
 *   rules     — [ { title, body } ]
 *   partners  — [ { name, url, tier, logo_path } ]
 *   calendar  — [ { name, date, venue, status, url } ]  (manual; no tournaments)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->json('rules')->nullable()->after('points');
            $table->json('partners')->nullable()->after('rules');
            $table->json('calendar')->nullable()->after('partners');
        });
    }

    public function down(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->dropColumn(['rules', 'partners', 'calendar']);
        });
    }
};
