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
use Illuminate\Support\Facades\DB;

/**
 * The visitors of a period: the sum of each day's, since a visitor cannot be recognised from one day to the next.
 * Not under report filters; nothing, and no read, for a site that does not count them.
 */
class VisitorReports
{
    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * @return array{total: int, previous: ?int, series: list<array{date: string, count: int}>}|null
     */
    public function report(Website $site, array $period): ?array
    {
        if (! $site->track_visitors || ! empty($period['filters'])) {
            return null;
        }
        $previous = ($period['compare'] ?? null) === 'previous' ? $this->periods->previousPeriod($period, $site) : null;
        $days = DB::table('stats_visitor_daily')->where('website_id', $site->id)->whereBetween('stat_date', [($previous ?? $period)['from'], $period['to']])->pluck('visitors', 'stat_date')
            ->mapWithKeys(fn (mixed $count, string $date): array => [substr($date, 0, 10) => (int) $count]);
        $series = array_map(fn (string $date): array => ['date' => $date, 'count' => $days[$date] ?? 0], DailyTotals::days($period));

        return [
            'total' => array_sum(array_column($series, 'count')),
            'previous' => $previous ? (int) $days->filter(fn (int $count, string $date): bool => $date < $period['from'])->sum() : null,
            'series' => $series,
        ];
    }
}
