<?php

/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('websites', 'track_visitors')) {
            Schema::table('websites', fn (Blueprint $table) => $table->boolean('track_visitors')->default(false));
        }
        if (! Schema::hasTable('visitor_salts')) {
            Schema::create('visitor_salts', function (Blueprint $table): void {
                $table->date('stat_date')->primary();
                $table->char('salt', 64);
            });
        }
        if (! Schema::hasTable('visitor_seen')) {
            Schema::create('visitor_seen', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                $table->date('stat_date');
                // Of the address and the browser, under the salt of the day; destroyed with it.
                $table->char('visitor_hash', 64);
                $table->primary(['website_id', 'stat_date', 'visitor_hash'], 'visitor_seen_pk');
                $table->index('stat_date');
            });
        }
        if (! Schema::hasTable('stats_visitor_daily')) {
            Schema::create('stats_visitor_daily', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                $table->date('stat_date');
                $table->unsignedBigInteger('visitors')->default(0);
                $table->primary(['website_id', 'stat_date'], 'stats_visitor_daily_pk');
            });
        }
    }

    public function down(): void
    {
        foreach (['stats_visitor_daily', 'visitor_seen', 'visitor_salts'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasColumn('websites', 'track_visitors')) {
            Schema::table('websites', fn (Blueprint $table) => $table->dropColumn('track_visitors'));
        }
    }
};
