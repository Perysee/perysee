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

namespace App\Analytics\Insights;

use App\Models\Website;
use Illuminate\Support\Carbon;

/** Traffic: how many days of the period were ahead of the same day before, with the running totals of both periods. */
final class DaysAhead extends Insight
{
    /** Days a period needs before "ahead on N of M days" means anything. */
    public const MIN_DAYS = 7;

    /**
     * @param  array{days: list<array{date: string, current: int, previous: int, gap: int}>, ahead: int, total: int, delta: int}|null  $gap
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, ?array $gap): ?array
    {
        if ($gap === null || $gap['total'] < self::MIN_DAYS || $gap['total'] >= $gap['ahead'] * 2 || $gap['delta'] <= 0) {
            return null;
        }
        $days = array_column($gap['days'], 'date');
        $now = $before = [];
        $sumNow = $sumBefore = 0;
        foreach ($gap['days'] as $day) {
            $now[] = $sumNow += $day['current'];
            $before[] = $sumBefore += $day['previous'];
        }
        $best = collect($gap['days'])->sortBy([['current', 'desc'], ['date', 'asc']])->first();

        return self::make('days-ahead',
            __('Ahead :ahead days out of :total', ['ahead' => $gap['ahead'], 'total' => $gap['total']]),
            __(':count pageviews more, added up day after day.', ['count' => self::number($gap['delta'])]),
            'steps',
            [['key' => 'current', 'label' => __('This period, running total'), 'data' => self::points($days, $now)], ['key' => 'previous', 'label' => __('Previous'), 'data' => self::points($days, $before)]],
            ['label' => __('Open the best day, :date', ['date' => Carbon::parse($best['date'])->format('M j')]), 'url' => route('sites.overview', ['website' => $site], false).'?'.http_build_query(['from' => $best['date'], 'to' => $best['date']])]);
    }
}
