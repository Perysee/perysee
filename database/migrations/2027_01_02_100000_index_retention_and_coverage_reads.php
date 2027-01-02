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

/**
 * Indexes for reads that otherwise go through a whole table or a whole site: the purges take the oldest days of the
 * daily tables across sites, a report reads the sessions a site started in a period, and reports and backfills walk the
 * events of a site in id order. Additive: MariaDB builds each index online, without blocking reads or writes, and a run
 * that was interrupted can be run again.
 */
return new class extends Migration
{
    /** @var array<string, array<string, list<string>>> */
    private const INDEXES = [
        'stats_segment_daily' => ['stats_segment_daily_stat_date_index' => ['stat_date']],
        'stats_segment_hourly' => ['stats_segment_hourly_stat_date_index' => ['stat_date']],
        'stats_goal_daily' => ['stats_goal_daily_stat_date_index' => ['stat_date']],
        'stats_event_property_daily' => ['stats_event_property_daily_stat_date_index' => ['stat_date', 'website_id']],
        'stats_vital_daily' => ['stats_vital_daily_stat_date_index' => ['stat_date']],
        'stats_reading_daily' => ['stats_reading_daily_stat_date_index' => ['stat_date']],
        'stats_crawler_daily' => ['stats_crawler_daily_stat_date_index' => ['stat_date']],
        'stats_visitor_daily' => ['stats_visitor_daily_stat_date_index' => ['stat_date']],
        'measured_sessions' => ['measured_sessions_site_first_seen_index' => ['website_id', 'first_seen_at']],
        'events' => ['events_site_id_index' => ['website_id', 'id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            foreach ($indexes as $index => $columns) {
                if (Schema::hasTable($name) && ! Schema::hasIndex($name, $index)) {
                    Schema::table($name, fn (Blueprint $table) => $table->index($columns, $index));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            foreach (array_keys($indexes) as $index) {
                if (Schema::hasTable($name) && Schema::hasIndex($name, $index)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropIndex($index));
                }
            }
        }
    }
};
