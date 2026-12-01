<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Global" / association ranking: a ranking system managed by an admin, fed by
 * tournaments from ANY manager. Admin-managed systems are invisible to managers
 * and aggregate players by normalized name alone (owner-agnostic), so the same
 * person merges across managers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->boolean('admin_managed')->default(false)->after('scope');
        });
    }

    public function down(): void
    {
        Schema::table('ranking_systems', function (Blueprint $table) {
            $table->dropColumn('admin_managed');
        });
    }
};
