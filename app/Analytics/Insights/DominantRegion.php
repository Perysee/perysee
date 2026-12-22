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

/** Countries: the continent that most of the views come from, stacked by day against the United States and the rest. */
final class DominantRegion extends Insight
{
    /** The share of the known-country views, in percent, from which a region is dominant. */
    public const MIN_SHARE = 50;

    /** Views with a known country under which a share says nothing. */
    public const MIN_VIEWS = 20;

    /**
     * @param  array<string, mixed>  $regions  the output of CountryReports::regions()
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, array $regions): ?array
    {
        $top = $regions['regionShare'];
        if ($top === null || $top['share'] < self::MIN_SHARE || $regions['known'] < self::MIN_VIEWS) {
            return null;
        }
        $days = array_column($regions['days'], 'date');
        $series = [];
        foreach ($regions['groups'] as $group) {
            if (array_sum($group['counts']) > 0) {
                $series[] = ['key' => $group['key'], 'label' => __($group['label']), 'data' => self::points($days, $group['counts'])];
            }
        }
        $first = $regions['firstOutside'];
        $body = $first === null ? __('No other region sends views yet.') : ($first['change'] === null
            ? __(':country is the first market outside it.', ['country' => $first['name']])
            : __(':country is the first market outside it, :change in :days days.', ['country' => $first['name'], 'change' => sprintf('%+d %%', $first['change']), 'days' => count($days)]));

        return self::make('dominant-region', __(':percent % of views come from :region', ['percent' => (int) round($top['share']), 'region' => __($top['label'])]), $body, 'stacked', $series,
            ['label' => __('Filter on :region', ['region' => __($top['label'])]), 'url' => self::link($site, $period, 'countries', ['filters' => ['country' => $regions['filterCountries']]]), 'complete' => $regions['filterComplete']]);
    }
}
