<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stats_broken_link_daily')) {
            Schema::create('stats_broken_link_daily', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                $table->date('stat_date');
                // Of the address and of where the link was: one row per pair and day.
                $table->char('link_hash', 64);
                $table->string('path', 64);
                $table->string('source', 64);
                $table->unsignedBigInteger('metric_count')->default(0);
                $table->primary(['website_id', 'stat_date', 'link_hash'], 'stats_broken_link_daily_pk');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stats_broken_link_daily');
    }
};
