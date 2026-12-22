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

/** Goals: the first goal of the site, the share of the sessions that reach it, and its conversions day by day. */
final class MainGoal extends Insight
{
    /** Sessions a period needs before a rate is a sentence. */
    public const MIN_SESSIONS = 5;

    /**
     * @param  array<string, mixed>|null  $goal  an entry of GoalTrends::forList() with `name`, `url`, `conversions`, `sessions`, `rate`, `series`
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, ?array $goal): ?array
    {
        if ($goal === null || ($goal['sessions'] ?? 0) < self::MIN_SESSIONS || ! $goal['conversions'] || $goal['rate'] === null) {
            return null;
        }

        return self::make('main-goal', __(':percent% of sessions reach ":goal"', ['percent' => rtrim(rtrim(number_format($goal['rate'], 1, '.', ''), '0'), '.'), 'goal' => $goal['name']]),
            __(':count sessions converted out of :total.', ['count' => self::number($goal['conversions']), 'total' => self::number($goal['sessions'])]),
            'bars', [['key' => 'conversions', 'label' => __('Conversions per day'), 'data' => array_map(fn (array $point): array => ['date' => $point['date'], 'count' => (int) $point['conversions']], $goal['series'])]],
            ['label' => __('See where they come from'), 'url' => $goal['url']]);
    }
}
