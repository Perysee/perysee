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
 * The bounce rate: the share of the sessions that ended with one page and nothing else. Read from the counts made
 * when a session closes, so a visit still going on is not one; days before these counts have no rate. Daily only,
 * and not under report filters.
 */
class BounceReports
{
    /** The most values of a dimension given with their own rate. */
    public const ROWS = 500;

    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * The rate of the period and of each of its days, and of the period before when it is compared. One read; none
     * for a site that does not measure sessions or under report filters.
     *
     * @return array{rate: ?int, previous: ?int, series: list<array{date: string, rate: ?int}>}
     */
    public function report(Website $site, array $period): array
    {
        if (! $this->measured($site, $period)) {
            return ['rate' => null, 'previous' => null, 'series' => []];
        }
        $previous = ($period['compare'] ?? null) === 'previous' ? $this->periods->previousPeriod($period, $site) : null;
        $days = [];
        foreach ($this->query($site, ($previous ?? $period)['from'], $period['to'], 'entry')->selectRaw('stat_date, dimension_type, SUM(metric_count) AS total')->groupBy('stat_date', 'dimension_type')->get() as $row) {
            $days[substr((string) $row->stat_date, 0, 10)][$row->dimension_type] = (int) $row->total;
        }
        $total = function (array $dates) use ($days): ?int {
            $sum = fn (string $type): int => array_sum(array_map(fn (string $date): int => $days[$date][$type] ?? 0, $dates));

            return self::rate($sum('bounce_entry'), $sum('closed_entry'));
        };
        $dates = DailyTotals::days($period);

        return [
            'rate' => $total($dates), 'previous' => $previous ? $total(DailyTotals::days($previous)) : null,
            'series' => array_map(fn (string $date): array => ['date' => $date, 'rate' => $total([$date])], $dates),
        ];
    }

    /**
     * The rate of each entry page ("entry") or entry source ("source") of the period.
     *
     * @return array<string, int>
     */
    public function by(Website $site, array $period, string $kind): array
    {
        if (! $this->measured($site, $period)) {
            return [];
        }
        $counts = [];
        foreach ($this->query($site, $period['from'], $period['to'], $kind)->selectRaw('dimension_type, MIN(dimension_value) AS value, SUM(metric_count) AS total')->groupBy('dimension_type', 'dimension_hash')->orderByDesc(DB::raw('SUM(metric_count)'))->limit(self::ROWS * 2)->get() as $row) {
            $counts[$row->value][str_starts_with($row->dimension_type, 'closed_') ? 0 : 1] = (int) $row->total;
        }
        ksort($counts);
        $rates = [];
        foreach ($counts as $value => $count) {
            if (isset($count[0])) {
                $rates[$value] = self::rate($count[1] ?? 0, $count[0]);
            }
        }

        return $rates;
    }

    private function measured(Website $site, array $period): bool
    {
        return $site->tracking_mode === 'sessions' && empty($period['filters']);
    }

    private function query(Website $site, string $from, string $to, string $kind): Builder
    {
        return DB::table('stats_dimension_daily')->where('website_id', $site->id)->whereIn('dimension_type', ['closed_'.$kind, 'bounce_'.$kind])->whereBetween('stat_date', [$from, $to]);
    }

    private static function rate(int $bounced, int $closed): ?int
    {
        return $closed === 0 ? null : (int) round($bounced * 100 / $closed);
    }
}
