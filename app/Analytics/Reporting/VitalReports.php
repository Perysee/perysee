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

    /**
     * @return array{all: array<string, mixed>, rows: list<array<string, mixed>>, limit: int}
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

        return ['all' => $this->metrics($query()->selectRaw($sums)->first()), 'rows' => $rows, 'limit' => self::ROWS];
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
