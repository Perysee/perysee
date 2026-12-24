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

use App\Analytics\Aggregation\UpsertIncrement;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * The daily counters of Web Vitals (tracker 1.5.0). A page view adds its grades to the row of its page and day: no
 * event is stored, so the audience figures are untouched. The pages of a site and a day are bounded, and the days
 * past the retention of statistics leave when a new day starts, so the scheduler has nothing more to do.
 */
class VitalStats
{
    public const MAX_PAGES = 200;

    public const OTHER = '(other)';

    public const METRICS = ['lcp', 'inp', 'cls'];

    public const GRADES = ['g' => 'good', 'm' => 'mid', 'p' => 'poor'];

    public function __construct(private readonly InstanceHealth $health) {}

    /**
     * @param  array<string, string>  $grades  one of g, m, p per measured metric
     */
    public function record(Website $site, string $path, array $grades): void
    {
        $date = now($site->timezone)->toDateString();
        $columns = [];
        foreach ($grades as $metric => $grade) {
            $columns[] = $metric.'_'.self::GRADES[$grade];
        }
        $row = fn () => DB::table('stats_vital_daily')->where('website_id', $site->id)->where('stat_date', $date);
        if (! $row()->where('path_hash', hash('sha256', $path))->exists()) {
            $pages = $row()->count();
            if ($pages === 0) {
                $cutoff = now('UTC')->subDays($this->health->retentionDays('stats_retention_days') + 1)->toDateString();
                DB::table('stats_vital_daily')->where('website_id', $site->id)->where('stat_date', '<', $cutoff)->delete();
            } elseif ($pages >= self::MAX_PAGES) {
                $path = self::OTHER;
            }
        }
        $values = ['website_id' => $site->id, 'stat_date' => $date, 'path_hash' => hash('sha256', $path), 'path' => $path];
        foreach (self::METRICS as $metric) {
            foreach (self::GRADES as $grade) {
                $values[$metric.'_'.$grade] = (int) in_array($metric.'_'.$grade, $columns, true);
            }
        }
        DB::table('stats_vital_daily')->upsert([$values], ['website_id', 'stat_date', 'path_hash'], UpsertIncrement::columns($columns));
    }
}
