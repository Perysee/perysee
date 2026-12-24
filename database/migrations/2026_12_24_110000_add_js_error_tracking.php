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
        if (! Schema::hasColumn('websites', 'track_errors')) {
            Schema::table('websites', fn (Blueprint $table) => $table->boolean('track_errors')->default(false));
        }
        if (! Schema::hasTable('stats_js_error_daily')) {
            Schema::create('stats_js_error_daily', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                $table->date('stat_date');
                // Of the message, the file and line, the page and the browser.
                $table->char('row_hash', 64);
                $table->string('message', 64);
                $table->string('source', 64);
                $table->string('path', 512);
                $table->string('browser', 64);
                $table->unsignedBigInteger('metric_count')->default(0);
                $table->primary(['website_id', 'stat_date', 'row_hash'], 'stats_js_error_daily_pk');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stats_js_error_daily');
        if (Schema::hasColumn('websites', 'track_errors')) {
            Schema::table('websites', fn (Blueprint $table) => $table->dropColumn('track_errors'));
        }
    }
};
