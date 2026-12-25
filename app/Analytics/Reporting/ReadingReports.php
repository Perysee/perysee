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

namespace App\Analytics\Reporting;

use App\Analytics\Ingestion\ReadingStats;
use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How the pages of a site are read: time on screen and share of the views that reach each depth.
 */
class ReadingReports
{
    public const ROWS = 50;

    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * @return array{total: int, previous: int, series: list<array{date: string, count: int}>, before_series: list<int>, previous_figures: array<string, int>, all: array<string, int>, rows: list<array<string, mixed>>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (array $range): Builder => DB::table('stats_reading_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$range['from'], $range['to']]);
        $sums = 'COALESCE(SUM(views), 0) AS views, COALESCE(SUM(seconds), 0) AS seconds';
        foreach (ReadingStats::DEPTHS as $level) {
            $sums .= ", COALESCE(SUM(depth_{$level}), 0) AS depth_{$level}";
        }
        $figures = function (object $row): array {
            $views = (int) $row->views;
            $figures = ['views' => $views, 'seconds' => $views === 0 ? 0 : (int) round($row->seconds / $views)];
            foreach (ReadingStats::DEPTHS as $level) {
                $figures['depth'.$level] = $views === 0 ? 0 : min(100, (int) round($row->{'depth_'.$level} * 100 / $views));
            }

            return $figures;
        };
        $rows = $query($period)->selectRaw('MIN(path) AS path, '.$sums)->groupBy('path_hash')->orderByDesc(DB::raw('SUM(views)'))->orderBy(DB::raw('MIN(path)'))->limit(self::ROWS)->get()
            ->map(fn (object $row): array => ['path' => $row->path] + $figures($row))->all();
        $days = $query($period)->selectRaw('stat_date, SUM(views) AS total')->groupBy('stat_date')->get()->mapWithKeys(fn (object $row): array => [substr((string) $row->stat_date, 0, 10) => (int) $row->total]);
        $series = array_map(fn (string $date): array => ['date' => $date, 'count' => $days[$date] ?? 0], DailyTotals::days($period));
        $earlier = $this->periods->previousPeriod($period, $site);
        $old = $query($earlier)->selectRaw('stat_date, SUM(views) AS total')->groupBy('stat_date')->get()->mapWithKeys(fn (object $row): array => [substr((string) $row->stat_date, 0, 10) => (int) $row->total]);
        $all = $figures($query($period)->selectRaw($sums)->first());
        $before = $figures($query($earlier)->selectRaw($sums)->first());

        return ['total' => $all['views'], 'previous' => $before['views'], 'series' => $series, 'before_series' => array_map(fn (string $date): int => $old[$date] ?? 0, DailyTotals::days($earlier)), 'previous_figures' => $before, 'all' => $all, 'rows' => $rows, 'limit' => self::ROWS];
    }
}
