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

namespace App\Analytics\Ingestion;

use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a table of one row per page and day bounded: past the limit, new pages count together, and the days past the
 * retention of statistics leave when a new day starts, so the scheduler has nothing more to do.
 */
class DailyPageRows
{
    public const MAX_PAGES = 200;

    public const OTHER = '(other)';

    public function __construct(private readonly InstanceHealth $health) {}

    /** The path a measure of today is counted under. */
    public function path(string $table, Website $site, string $date, string $path): string
    {
        $row = fn () => DB::table($table)->where('website_id', $site->id)->where('stat_date', $date);
        if ($row()->where('path_hash', hash('sha256', $path))->exists()) {
            return $path;
        }
        $pages = $row()->count();
        if ($pages === 0) {
            $cutoff = now('UTC')->subDays($this->health->retentionDays('stats_retention_days') + 1)->toDateString();
            DB::table($table)->where('website_id', $site->id)->where('stat_date', '<', $cutoff)->delete();
        }

        return $pages >= self::MAX_PAGES ? self::OTHER : $path;
    }
}
