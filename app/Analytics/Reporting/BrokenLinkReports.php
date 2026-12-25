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

use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The addresses of a site that were not found, with where each link was. Reads the daily counters only and ignores
 * the report filters: the counters carry no other dimension.
 */
class BrokenLinkReports
{
    public const ROWS = 100;

    public function __construct(private readonly DailyTotals $totals) {}

    /**
     * @return array{total: int, previous: int, series: list<array{date: string, count: int}>, rows: list<array{path: string, source: string, count: int}>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (): Builder => DB::table('stats_broken_link_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']]);
        $rows = $query()->selectRaw('MIN(path) AS path, MIN(source) AS source, SUM(metric_count) AS total')->groupBy('link_hash')
            ->orderByDesc(DB::raw('SUM(metric_count)'))->orderBy(DB::raw('MIN(path)'))->limit(self::ROWS)->get()
            ->map(fn (object $row): array => ['path' => $row->path, 'source' => $row->source, 'count' => (int) $row->total])->all();

        return $this->totals->of('stats_broken_link_daily', $site, $period) + ['rows' => $rows, 'limit' => self::ROWS];
    }
}
