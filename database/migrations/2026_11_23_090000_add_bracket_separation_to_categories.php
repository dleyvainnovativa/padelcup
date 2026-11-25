<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores the group-separation report for a hybrid category's bracket: whether
 * the qualifier binding was rearranged to avoid same-group meetings before
 * round 3, how many collisions were fixed, any residual, and the ORIGINAL
 * (pre-correction) round-1 pairing so the manager can compare both brackets.
 * Null until the bracket first binds at group completion.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->json('bracket_separation')->nullable()->after('bracket_seeding');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('bracket_separation');
        });
    }
};
