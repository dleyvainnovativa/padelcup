<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks when leaders were reminded of a jornada's submission deadline, so the
 * reminder command (league:remind-deadlines) sends once per jornada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->timestamp('deadline_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->dropColumn('deadline_reminded_at');
        });
    }
};
