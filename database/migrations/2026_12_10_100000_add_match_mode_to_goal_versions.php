<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a path goal compares its value with the page path: exact (every version written before this column),
     * prefix or wildcard (App\Goals\PathMatcher). Additive and safe to run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('goal_versions') && ! Schema::hasColumn('goal_versions', 'match_mode')) {
            Schema::table('goal_versions', fn (Blueprint $table) => $table->string('match_mode', 10)->default('exact'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('goal_versions') && Schema::hasColumn('goal_versions', 'match_mode')) {
            Schema::table('goal_versions', fn (Blueprint $table) => $table->dropColumn('match_mode'));
        }
    }
};
