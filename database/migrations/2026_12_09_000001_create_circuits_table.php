<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Circuits — a thin umbrella that groups several ranking systems as the
 * seasons of one ongoing series (e.g. "Circuito AVP" with seasons 2025, 2026…).
 * The circuit holds no points of its own; each season is a full RankingSystem
 * with its own tournaments, ledger and (later) its own public info sections.
 * Admin-managed, like global rankings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circuits', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();          // public URL: /circuitos/{slug}
            $table->string('owner_label', 80)->nullable();  // "AVP", association name
            $table->string('cover_image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circuits');
    }
};
