<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Automatic tracking of a site (tracker 1.3.0): outbound links, downloads and pages not found, all off by default. */
    private const COLUMNS = ['track_outbound', 'track_downloads', 'track_404'];

    /** Additive and safe to run again. */
    public function up(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('websites', $column)) {
                Schema::table('websites', fn (Blueprint $table) => $table->boolean($column)->default(false));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('websites', $column)) {
                Schema::table('websites', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
