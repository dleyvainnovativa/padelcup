<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-tournament ad performance: impressions (an ad slide actually shown) and
 * clicks, keyed by (ad, tournament). This gives global ads real per-tournament
 * attribution that the single lifetime `ads.clicks` counter can't — and powers
 * impressions + CTR on the analytics PDF.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ad_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();

            $table->unique(['ad_id', 'tournament_id']);
            $table->index('tournament_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_stats');
    }
};
