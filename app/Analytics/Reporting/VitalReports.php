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

use App\Analytics\Ingestion\VitalStats;
use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Web Vitals per page. A measure is rated as search engines do: good when three page views in four are, poor when more
 * than one in four is, to be improved otherwise.
 */
class VitalReports
{
    public const ROWS = 50;

    public function __construct(private readonly PeriodResolver $periods) {}

    /**
     * @return array{all: array<string, mixed>, previous: array<string, mixed>, series: list<array<string, mixed>>, rows: list<array<string, mixed>>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (): Builder => DB::table('stats_vital_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']]);
        $sums = [];
        foreach (VitalStats::METRICS as $metric) {
            foreach (VitalStats::GRADES as $grade) {
                $sums[] = "COALESCE(SUM({$metric}_{$grade}), 0) AS {$metric}_{$grade}";
            }
        }
        $sums = implode(', ', $sums);
        // A page view is counted once, by whichever measure most views of the page had.
        $views = fn (array $row): int => max(array_map(fn (string $metric): int => $row[$metric]['measured'] ?? 0, VitalStats::METRICS));
        $rows = $query()->selectRaw('MIN(path) AS path, '.$sums)->groupBy('path_hash')
            ->orderByDesc(DB::raw('SUM(lcp_good + lcp_mid + lcp_poor + cls_good + cls_mid + cls_poor)'))->orderBy(DB::raw('MIN(path)'))->limit(self::ROWS)->get()
            ->map(function (object $row) use ($views): array {
                $metrics = $this->metrics($row);

                return ['path' => $row->path, 'views' => $views($metrics)] + $metrics;
            })->all();

        // The pages with the most poor views come first: that is where to act.
        $poor = fn (array $row): int => array_sum(array_map(fn (string $metric): int => ($row[$metric]['rating'] ?? null) === 'poor' ? 2 : (($row[$metric]['rating'] ?? null) === 'improve' ? 1 : 0), VitalStats::METRICS));
        usort($rows, fn (array $a, array $b): int => [$poor($b), $b['views'], $a['path']] <=> [$poor($a), $a['views'], $b['path']]);
        $days = $query()->selectRaw('stat_date, '.$sums)->groupBy('stat_date')->get()->keyBy(fn (object $row): string => substr((string) $row->stat_date, 0, 10));
        $series = array_map(function (string $date) use ($days): array {
            $metrics = isset($days[$date]) ? $this->metrics($days[$date]) : [];

            return ['date' => $date] + array_combine(VitalStats::METRICS, array_map(fn (string $metric): ?int => $metrics[$metric]['good'] ?? null, VitalStats::METRICS));
        }, DailyTotals::days($period));
        $before = $this->periods->previousPeriod($period, $site);
        $previous = DB::table('stats_vital_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$before['from'], $before['to']])->selectRaw($sums)->first();

        return ['all' => $this->metrics($query()->selectRaw($sums)->first()), 'previous' => $this->metrics($previous), 'series' => $series, 'rows' => $rows, 'limit' => self::ROWS];
    }

    /**
     * @return array<string, ?array{measured: int, good: int, poor: int, rating: string}>
     */
    private function metrics(object $row): array
    {
        $metrics = [];
        foreach (VitalStats::METRICS as $metric) {
            [$good, $mid, $poor] = [(int) $row->{$metric.'_good'}, (int) $row->{$metric.'_mid'}, (int) $row->{$metric.'_poor'}];
            $measured = $good + $mid + $poor;
            $metrics[$metric] = $measured === 0 ? null : ['measured' => $measured, 'good' => (int) round($good * 100 / $measured), 'poor' => (int) round($poor * 100 / $measured),
                'rating' => $good * 4 >= $measured * 3 ? 'good' : ($poor * 4 > $measured ? 'poor' : 'improve')];
        }

        return $metrics;
    }
}
