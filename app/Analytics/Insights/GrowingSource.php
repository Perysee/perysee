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

use App\Analytics\Reporting\RowTrends;
use App\Analytics\Reporting\WhatChanged;
use App\Models\Website;

/** Home: the source that gained the most views against the previous period, with both daily series. */
final class GrowingSource extends Insight
{
    /** A period shorter than this has no curve worth drawing. */
    public const MIN_DAYS = 2;

    /**
     * @param  list<array{value: string, label?: string, count: int}>  $current  the sources of the period, biggest first
     * @param  list<array{value: string, label?: string, count: int}>  $previous
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, array $previousPeriod, array $current, array $previous): ?array
    {
        $trends = app(RowTrends::class);
        $days = $trends->days($period);
        if (count($days) < self::MIN_DAYS) {
            return null;
        }
        $changed = app(WhatChanged::class)->describe(array_slice($current, 0, 30), array_slice($previous, 0, 30));
        if ($changed === null || $changed['direction'] !== 'up') {
            return null;
        }
        $now = $trends->series($site, $period, 'source', [$changed['value']])[$changed['value']];
        $before = $trends->series($site, $previousPeriod, 'source', [$changed['value']])[$changed['value']];

        return self::make('growing-source',
            __(':source drives the growth', ['source' => $changed['label']]),
            __(':count more views than the period before.', ['count' => self::number($changed['delta'])]),
            'steps',
            [['key' => 'current', 'label' => __('This period'), 'data' => self::points($days, $now)], ['key' => 'previous', 'label' => __('Previous'), 'data' => self::points($days, array_slice($before, 0, count($days)))]],
            ['label' => __('Filter on :source', ['source' => $changed['label']]), 'url' => self::link($site, $period, 'sources', ['filters' => ['source' => [$changed['value']]]])]);
    }
}
