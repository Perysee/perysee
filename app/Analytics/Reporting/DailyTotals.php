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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The total of a daily counter over a period, over the period before, and one point per day for the chart.
 */
class DailyTotals
{
    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * @return array{total: int, previous: int, series: list<array{date: string, count: int}>, before: list<int>}
     */
    public function of(string $table, Website $site, array $period): array
    {
        $previous = $this->periods->previousPeriod($period, $site);
        $days = DB::table($table)->where('website_id', $site->id)->whereBetween('stat_date', [$previous['from'], $period['to']])
            ->selectRaw('stat_date, SUM(metric_count) AS total')->groupBy('stat_date')->get()
            ->mapWithKeys(fn (object $row): array => [substr((string) $row->stat_date, 0, 10) => (int) $row->total]);
        $series = array_map(fn (string $date): array => ['date' => $date, 'count' => $days[$date] ?? 0], self::days($period));

        return ['total' => array_sum(array_column($series, 'count')), 'previous' => (int) $days->filter(fn (int $total, string $date): bool => $date < $period['from'])->sum(), 'series' => $series, 'before' => array_map(fn (string $date): int => $days[$date] ?? 0, self::days($previous))];
    }

    /**
     * @return list<string>
     */
    public static function days(array $period): array
    {
        $days = [];
        for ($day = Carbon::createFromFormat('!Y-m-d', $period['from']); $day->toDateString() <= $period['to']; $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }
}
