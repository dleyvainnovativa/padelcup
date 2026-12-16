<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team-league module — Phase 0 foundation.
 * A league is a manager-owned competition served on the league subdomain.
 * Teams, jornadas, pairs, fixtures and standings arrive in later phases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leagues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 140);
            $table->string('slug', 160)->unique();          // public: liga.voleo.mx/{slug}
            $table->string('region', 120)->nullable();      // overall league region/scope label
            $table->text('description')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leagues');
    }
};
