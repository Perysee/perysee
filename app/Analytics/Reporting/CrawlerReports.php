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
 * Which AI robots read the site, and which pages.
 */
class CrawlerReports
{
    public const ROWS = 50;

    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * @return array{total: int, previous: int, series: list<array{date: string, count: int}>, before: list<int>, bots: list<array<string, mixed>>, pages: list<array{path: string, hits: int, bots: int}>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (array $range): Builder => DB::table('stats_crawler_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$range['from'], $range['to']]);
        $byDay = fn (array $range) => $query($range)->selectRaw('stat_date, SUM(hits) AS total')->groupBy('stat_date')->get()->mapWithKeys(fn (object $row): array => [substr((string) $row->stat_date, 0, 10) => (int) $row->total]);
        $previous = $this->periods->previousPeriod($period, $site);
        $now = $byDay($period);
        $old = $byDay($previous);
        $series = array_map(fn (string $date): array => ['date' => $date, 'count' => $now[$date] ?? 0], DailyTotals::days($period));
        $oldBots = $query($previous)->selectRaw('bot, SUM(hits) AS total')->groupBy('bot')->pluck('total', 'bot');
        $bots = $query($period)->selectRaw('bot, SUM(hits) AS total, COUNT(DISTINCT path) AS pages')->groupBy('bot')->orderByDesc(DB::raw('SUM(hits)'))->orderBy('bot')->get()
            ->map(fn (object $row): array => ['bot' => $row->bot, 'hits' => (int) $row->total, 'pages' => (int) $row->pages, 'previous' => (int) ($oldBots[$row->bot] ?? 0)])->all();
        $pages = $query($period)->selectRaw('path, SUM(hits) AS total, COUNT(DISTINCT bot) AS bots')->groupBy('path')->orderByDesc(DB::raw('SUM(hits)'))->orderBy('path')->limit(self::ROWS)->get()
            ->map(fn (object $row): array => ['path' => $row->path, 'hits' => (int) $row->total, 'bots' => (int) $row->bots])->all();

        return ['total' => (int) $now->sum(), 'previous' => (int) $old->sum(), 'series' => $series, 'before' => array_map(fn (string $date): int => $old[$date] ?? 0, DailyTotals::days($previous)), 'bots' => $bots, 'pages' => $pages, 'limit' => self::ROWS];
    }
}
