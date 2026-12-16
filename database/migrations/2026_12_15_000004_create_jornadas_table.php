<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jornadas — Phase 2. A round of the league with a date window and a submission
 * deadline. Status machine: abierta (leaders submit) → cerrada (manager reviews)
 * → calendarizada (schedule built). Leaders can only edit while abierta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jornadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('submission_deadline')->nullable();
            $table->string('status', 20)->default('abierta'); // abierta | cerrada | calendarizada
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jornadas');
    }
};
