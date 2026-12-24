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
        if (! Schema::hasColumn('websites', 'track_vitals')) {
            Schema::table('websites', fn (Blueprint $table) => $table->boolean('track_vitals')->default(false));
        }
        if (! Schema::hasTable('stats_vital_daily')) {
            Schema::create('stats_vital_daily', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                $table->date('stat_date');
                $table->char('path_hash', 64);
                $table->string('path', 512);
                // Page views graded good, needing improvement or poor, per measure.
                foreach (['lcp', 'inp', 'cls'] as $metric) {
                    foreach (['good', 'mid', 'poor'] as $grade) {
                        $table->unsignedBigInteger($metric.'_'.$grade)->default(0);
                    }
                }
                $table->primary(['website_id', 'stat_date', 'path_hash'], 'stats_vital_daily_pk');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stats_vital_daily');
        if (Schema::hasColumn('websites', 'track_vitals')) {
            Schema::table('websites', fn (Blueprint $table) => $table->dropColumn('track_vitals'));
        }
    }
};
