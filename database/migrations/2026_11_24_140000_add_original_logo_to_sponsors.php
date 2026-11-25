<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-sponsor opt-out of the theme logo filter. When true, the logo keeps its
 * original colors on the public pages (no brightness filter in light theme).
 * Default false preserves the current behavior for every existing sponsor.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->boolean('original_logo')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->dropColumn('original_logo');
        });
    }
};
