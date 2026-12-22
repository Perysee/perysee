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

/**
 * The geography of a period: views by continent, the share of the dominant region, the daily views of the regions
 * and, for one country, the pages read and the sources that brought its visitors. Continents come from the closed
 * table of Continents; the views of an unknown country count in no region.
 */
class CountryReports
{
    /** Pages and sources listed for the selected country. */
    public const DETAIL_ROWS = 5;

    /** Countries a filter can hold (see Filters). */
    public const FILTER_VALUES = 20;

    public function __construct(private RowTrends $trends, private Reports $reports) {}

    /**
     * @param  list<array<string, mixed>>  $ranking  the countries of the report, biggest first
     * @return array<string, mixed>
     */
    public function report(Website $site, array $period, array $ranking): array
    {
        // The map and the regions ignore the country filter, which only selects a country in the ranking.
        $world = $period;
        unset($world['filters']['country']);
        $regions = $this->regions($site, $world);

        return [
            'continents' => ['countries' => $regions['continentOf'], 'totals' => $regions['continents']],
            'regionShare' => $regions['regionShare'],
            'regionSeries' => array_map(fn (array $group): array => ['key' => $group['key'], 'label' => __($group['label']), 'data' => array_map(fn (string $date, int $count): array => ['date' => $date, 'count' => $count], array_column($regions['days'], 'date'), $group['counts'])], $regions['groups']),
            'detail' => $this->detail($site, $period, $ranking),
            'regions' => $regions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function regions(Website $site, array $world): array
    {
        $days = $this->trends->days($world);
        $index = array_flip($days);
        $compares = RowTrends::compares($world);
        $previousTotals = $compares ? $this->trends->totals($site, $this->reports->previousPeriod($world, $site), 'country') : [];
        $perDay = [];
        $totals = [];
        foreach ($this->trends->stream($site, $world, 'country') as [$country, $date, $count]) {
            $totals[$country] = ($totals[$country] ?? 0) + $count;
            $perDay[$country][$index[$date] ?? 0] = ($perDay[$country][$index[$date] ?? 0] ?? 0) + $count;
        }
        $allowed = $this->trends->verdict($site, $world)['percent_allowed'];
        $now = $before = [];
        $continentOf = [];
        foreach ($totals + $previousTotals as $country => $_) {
            if ($continent = Continents::of((string) $country)) {
                $continentOf[$country] = $continent;
                $now[$continent] = ($now[$continent] ?? 0) + ($totals[$country] ?? 0);
                $before[$continent] = ($before[$continent] ?? 0) + ($previousTotals[$country] ?? 0);
            }
        }
        $known = array_sum($now);
        arsort($now);
        $continents = [];
        foreach ($now as $key => $count) {
            $continents[] = ['key' => $key, 'label' => Continents::LABELS[$key], 'count' => $count, 'share' => $known > 0 ? round($count / $known * 100, 1) : 0.0, 'previous' => $compares ? $before[$key] : null, 'change' => $allowed ? RowTrends::percent($count, $before[$key]) : null];
        }
        $top = $continents[0] ?? null;
        $regionShare = $top && $top['count'] > 0 ? ['key' => $top['key'], 'label' => $top['label'], 'count' => $top['count'], 'share' => $top['share'], 'europe' => round(($now['EU'] ?? 0) / max(1, $known) * 100, 1)] : null;

        $groups = [];
        if ($regionShare) {
            $groups[] = ['key' => $regionShare['key'], 'label' => $regionShare['label'], 'counts' => array_fill(0, count($days), 0)];
            if ($regionShare['key'] !== 'NA') {
                $groups[] = ['key' => 'US', 'label' => 'United States', 'counts' => array_fill(0, count($days), 0)];
            }
            $groups[] = ['key' => 'other', 'label' => 'Elsewhere', 'counts' => array_fill(0, count($days), 0)];
        }
        $slot = array_flip(array_column($groups, 'key'));
        foreach ($perDay as $country => $counts) {
            $continent = $continentOf[$country] ?? null;
            if ($continent === null) {
                continue;
            }
            $group = match (true) {
                $continent === $regionShare['key'] => $regionShare['key'],
                $country === 'US' && isset($slot['US']) => 'US',
                default => 'other',
            };
            foreach ($counts as $day => $count) {
                $groups[$slot[$group]]['counts'][$day] += $count;
            }
        }
        $first = null;
        if ($regionShare) {
            foreach ($totals as $country => $count) {
                if (($continentOf[$country] ?? null) !== null && $continentOf[$country] !== $regionShare['key'] && ($first === null || $count > $first['count'])) {
                    $first = ['value' => (string) $country, 'name' => self::name((string) $country), 'count' => $count, 'change' => $allowed ? RowTrends::percent($count, $previousTotals[$country] ?? 0) : null];
                }
            }
        }
        // A filter takes at most twenty values: the biggest countries of the region, and a flag when more were seen.
        $inRegion = $regionShare ? array_filter($totals, fn (int $count, $country): bool => ($continentOf[$country] ?? null) === $regionShare['key'], ARRAY_FILTER_USE_BOTH) : [];
        arsort($inRegion);
        $filterCountries = array_map('strval', array_slice(array_keys($inRegion), 0, self::FILTER_VALUES));
        sort($filterCountries);

        return ['continents' => $continents, 'continentOf' => $continentOf, 'regionShare' => $regionShare, 'groups' => $groups, 'days' => array_map(fn (string $date): array => ['date' => $date], $days), 'known' => $known, 'firstOutside' => $first, 'filterCountries' => $filterCountries, 'filterComplete' => count($inRegion) <= self::FILTER_VALUES];
    }

    /**
     * The country selected by the filter, or the first of the ranking, with its top pages and sources.
     *
     * @param  list<array<string, mixed>>  $ranking
     * @return array{selected: string|null, name: string|null, pages: list<array<string, mixed>>, arrivesFrom: list<array<string, mixed>>}
     */
    private function detail(Website $site, array $period, array $ranking): array
    {
        $selected = $period['filters']['country'][0] ?? ($ranking[0]['value'] ?? null);
        if ($selected === null) {
            return ['selected' => null, 'name' => null, 'pages' => [], 'arrivesFrom' => []];
        }
        $one = $period;
        $one['filters']['country'] = [$selected];
        ksort($one['filters']);

        return [
            'selected' => $selected, 'name' => self::name($selected),
            'pages' => array_slice($this->reports->dimensions($site, $one, 'path'), 0, self::DETAIL_ROWS),
            'arrivesFrom' => array_slice($this->reports->dimensions($site, $one, 'source'), 0, self::DETAIL_ROWS),
        ];
    }

    /** The English name of a country code, or the code when the PHP intl extension is missing. */
    public static function name(string $code): string
    {
        if ($code !== 'Unknown' && class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'en');
            if ($name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }
}
