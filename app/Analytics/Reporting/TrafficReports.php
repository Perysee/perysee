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
 * What the traffic screens show besides the totals: pages per session, the gap with the same day before, the views by
 * weekday and by hour of the day. Every figure comes from the daily and hourly statistics, in the timezone of the site.
 */
class TrafficReports
{
    public function __construct(private Reports $reports, private RowTrends $trends, private SegmentReports $segments) {}

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $report  the overview of the period
     * @param  list<array<string, mixed>>  $series  the daily series of the period
     * @param  array<string, mixed>|null  $comparison  the comparison with its series when the caller has it
     * @return array{pagesPerSession: array<string, mixed>, gap: array<string, mixed>|null, weekdays: list<array<string, mixed>>|null, hours: array<string, mixed>}
     */
    public function props(Website $site, array $period, array $report, array $series, ?array $comparison = null): array
    {
        $comparison ??= RowTrends::compares($period) ? $this->trends->comparison($site, $period) : null;

        return [
            'pagesPerSession' => $this->pagesPerSession($site, $period, $report, $comparison),
            'gap' => $this->gap($period, $series, $comparison),
            'weekdays' => $this->weekdays($period, $series),
            'hours' => $this->hours($site, $period, $report),
        ];
    }

    /**
     * Pages per session: the pageviews of measured sessions over the sessions, null when sessions are not measured.
     * On a filtered report the pageviews of the selection stand for the measured ones, as the sessions do.
     *
     * @return array{value: float|null, previous: float|null, change: int|null, percent_allowed: bool, reason: string|null}
     */
    public function pagesPerSession(Website $site, array $period, array $report, ?array $comparison): array
    {
        $value = $this->ratio($period, $report);
        $previous = ($comparison['totals'] ?? null) === null ? null : $this->ratio($period, $comparison);
        $verdict = $this->trends->verdict($site, $period, 'sessions');
        $change = $verdict['percent_allowed'] && $value !== null && $previous ? (int) round(($value - $previous) / $previous * 100) : null;

        return ['value' => $value, 'previous' => $previous, 'change' => $change, 'percent_allowed' => $verdict['percent_allowed'], 'reason' => $verdict['reason']];
    }

    private function ratio(array $period, array $overview): ?float
    {
        $sessions = $overview['totals']['sessions'] ?? null;
        $views = ! empty($period['filters']) ? ($overview['totals']['pageviews'] ?? null) : ($overview['coverage']['measured_pageviews'] ?? null);
        if (! $sessions || $views === null) {
            return null;
        }

        return round($views / $sessions, 2);
    }

    /**
     * The pageviews of each day minus those of the same day of the previous period, matched by rank. Null for a period
     * read by hour.
     *
     * @return array{days: list<array{date: string, current: int, previous: int, gap: int}>, ahead: int, behind: int, total: int, delta: int}|null
     */
    public function gap(array $period, array $series, ?array $comparison): ?array
    {
        if ($period['granularity'] !== 'day' || empty($comparison['series'])) {
            return null;
        }
        $before = [];
        foreach ($comparison['series'] as $point) {
            if (($point['rank'] ?? null) !== null && $point['pageviews'] !== null) {
                $before[$point['rank']] = (int) $point['pageviews'];
            }
        }
        $days = [];
        foreach ($series as $rank => $point) {
            if ($point['pageviews'] === null || ! isset($before[$rank])) {
                return null;
            }
            $days[] = ['date' => $point['date'], 'current' => (int) $point['pageviews'], 'previous' => $before[$rank], 'gap' => (int) $point['pageviews'] - $before[$rank]];
        }

        return ['days' => $days, 'ahead' => count(array_filter($days, fn (array $day): bool => $day['gap'] > 0)), 'behind' => count(array_filter($days, fn (array $day): bool => $day['gap'] < 0)), 'total' => count($days), 'delta' => array_sum(array_column($days, 'gap'))];
    }

    /**
     * The views of each weekday of the period (ISO 1 = Monday), with the number of such days in it. Null when the
     * period is read by hour or the pageviews are not counted (an event filter).
     *
     * @return list<array{day: int, label: string, count: int, days: int}>|null
     */
    public function weekdays(array $period, array $series): ?array
    {
        if ($period['granularity'] !== 'day') {
            return null;
        }
        $labels = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $count = $days = array_fill(1, 7, 0);
        foreach ($series as $point) {
            if ($point['pageviews'] === null) {
                return null;
            }
            $weekday = Carbon::parse($point['date'])->dayOfWeekIso;
            $count[$weekday] += (int) $point['pageviews'];
            $days[$weekday]++;
        }

        return array_map(fn (int $day): array => ['day' => $day, 'label' => __($labels[$day]), 'count' => $count[$day], 'days' => $days[$day]], array_keys($labels));
    }

    /**
     * The views of each hour of the local day (0 to 23) over the period, from the hourly statistics. The hourly
     * history is purged before the daily one: when it holds fewer views than the daily statistics of the period, the
     * hours are unavailable rather than partial.
     *
     * @return array{available: bool, reason: string|null, timezone: string, values: list<int>|null, covered: int, expected: int|null}
     */
    public function hours(Website $site, array $period, array $report): array
    {
        $expected = $report['totals']['pageviews'];
        $none = ['available' => false, 'reason' => null, 'timezone' => $site->timezone, 'values' => null, 'covered' => 0, 'expected' => $expected];
        if ($expected === null) {
            return ['reason' => 'not_applicable'] + $none;
        }
        $query = ! empty($period['filters'])
            ? $this->segments->query($site, $period, true)->select('bucket_start')->selectRaw('SUM(pageviews) AS pageviews')->groupBy('bucket_start')
            : DB::table('stats_hourly')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']])->select('bucket_start', 'pageviews');
        $values = array_fill(0, 24, 0);
        $covered = 0;
        foreach ($query->cursor() as $row) {
            $values[Carbon::parse($row->bucket_start, 'UTC')->setTimezone($site->timezone)->hour] += (int) $row->pageviews;
            $covered += (int) $row->pageviews;
        }
        if ($covered < $expected) {
            return ['reason' => 'hourly_history_short', 'covered' => $covered] + $none;
        }

        return ['available' => true, 'values' => $values, 'covered' => $covered] + $none;
    }
}
