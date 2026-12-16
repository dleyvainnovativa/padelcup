<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduling parameters for a jornada's league calendar (Phase 3): the daily
 * play window, the match slot length, and how many courts run in parallel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->time('day_start')->default('09:00');
            $table->time('day_end')->default('21:00');
            $table->unsignedSmallInteger('slot_minutes')->default(90);
            $table->unsignedSmallInteger('courts')->default(2);
        });
    }

    public function down(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->dropColumn(['day_start', 'day_end', 'slot_minutes', 'courts']);
        });
    }
};
