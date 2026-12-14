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
    /**
     * Entry and exit pages and engaged sessions (sessions mode only). measured_sessions keeps what closing a session
     * needs; the engaged sessions are counted in the bucket of the session start. History is not recomputed: sessions
     * open when this runs have no entry and are closed without exit nor engagement.
     */
    private const SESSION_COLUMNS = ['entry_path', 'last_path', 'pageviews', 'named_events', 'closed_at'];

    private const INDEX = 'measured_sessions_closed_at_last_seen_at_index';

    /** Additive and safe to run again. */
    public function up(): void
    {
        foreach (['stats_daily', 'stats_hourly'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'engaged_sessions')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unsignedBigInteger('engaged_sessions')->default(0));
            }
        }
        if (! Schema::hasTable('measured_sessions')) {
            return;
        }
        $columns = [
            'entry_path' => fn (Blueprint $table) => $table->string('entry_path', 512)->nullable(),
            'last_path' => fn (Blueprint $table) => $table->string('last_path', 512)->nullable(),
            'pageviews' => fn (Blueprint $table) => $table->unsignedInteger('pageviews')->default(0),
            'named_events' => fn (Blueprint $table) => $table->unsignedInteger('named_events')->default(0),
            'closed_at' => fn (Blueprint $table) => $table->dateTime('closed_at', 3)->nullable(),
        ];
        foreach ($columns as $column => $define) {
            if (! Schema::hasColumn('measured_sessions', $column)) {
                Schema::table('measured_sessions', $define);
            }
        }
        if (! Schema::hasIndex('measured_sessions', self::INDEX)) {
            Schema::table('measured_sessions', fn (Blueprint $table) => $table->index(['closed_at', 'last_seen_at'], self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('measured_sessions')) {
            if (Schema::hasIndex('measured_sessions', self::INDEX)) {
                Schema::table('measured_sessions', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
            }
            foreach (self::SESSION_COLUMNS as $column) {
                if (Schema::hasColumn('measured_sessions', $column)) {
                    Schema::table('measured_sessions', fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        foreach (['stats_daily', 'stats_hourly'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'engaged_sessions')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('engaged_sessions'));
            }
        }
    }
};
