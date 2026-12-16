<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teams — Phase 1. Each team belongs to a league, has a region and a leader who
 * accesses a scoped portal via a signed magic link (the token). No password:
 * the token is a capability URL (revocable by rotating it), like the app's other
 * public share links.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->string('name', 140);
            $table->string('region', 120)->nullable();
            $table->string('cover_image_path')->nullable();
            // Leader identity (for audit/contact) + magic-link token.
            $table->string('leader_name', 120)->nullable();
            $table->string('leader_email', 160)->nullable();
            $table->string('leader_phone', 40)->nullable();
            $table->string('leader_token', 64)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
