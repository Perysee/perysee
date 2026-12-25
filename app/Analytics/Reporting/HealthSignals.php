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
 * What the home of a site says broke lately: an error or a broken link never seen before the last seven days, and a
 * page speed that is poor. A site with the three options off costs no query.
 */
class HealthSignals
{
    private const DAYS = 7;

    public function __construct(private readonly VitalReports $vitals, private readonly PeriodResolver $periods) {}

    /**
     * @return list<array{key: string, label: string, url: string}>
     */
    public function for(Website $site): array
    {
        $since = now($site->timezone)->subDays(self::DAYS - 1)->toDateString();
        $today = now($site->timezone)->toDateString();
        $signals = [];
        $add = function (string $key, string $label) use (&$signals, $site, $since, $today): void {
            $signals[] = ['key' => $key, 'label' => $label, 'url' => route('sites.'.$key, $site, false).'?from='.$since.'&to='.$today];
        };
        $fresh = fn (string $table, array $columns): int => DB::query()->fromSub(DB::table($table)->where('website_id', $site->id)->select($columns)->groupBy($columns)->havingRaw('MIN(stat_date) >= ?', [$since]), 'fresh')->count();

        if ($site->track_errors && ($count = $fresh('stats_js_error_daily', ['message', 'source'])) > 0) {
            $add('errors', $count === 1 ? '1 new JavaScript error' : $count.' new JavaScript errors');
        }
        if ($site->track_404 && ($count = $fresh('stats_broken_link_daily', ['link_hash'])) > 0) {
            $add('broken-links', $count === 1 ? '1 new broken link' : $count.' new broken links');
        }
        if ($site->track_vitals) {
            $report = $this->vitals->report($site, $this->periods->fromRange($site, $since, $today));
            $names = ['lcp' => 'loading', 'inp' => 'reaction', 'cls' => 'stability'];
            $poor = array_keys(array_filter($report['all'], fn (?array $metric, string $key): bool => $metric !== null && ($metric['rating'] === 'poor' || (($report['previous'][$key]['good'] ?? null) !== null && $report['previous'][$key]['good'] - $metric['good'] >= 10)), ARRAY_FILTER_USE_BOTH));
            if ($poor !== []) {
                $add('performance', 'Slower pages: check '.implode(' and ', array_map(fn (string $key): string => $names[$key], $poor)));
            }
        }

        return $signals;
    }
}
