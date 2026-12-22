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

/**
 * A sentence worth showing under "Worth knowing", with the small chart that backs it. An insight is a plain class
 * with a threshold named in a constant: it returns null when the data is too thin to say anything, and its words come
 * from a rule, never from a model.
 *
 * The array it returns:
 * `key`, `title`, `body`, `chart` (`type`: steps, stacked, bars or split; `series`: list of `key`, `label`, `data`
 * as `date` and `count`; `legend`: list of `key`, `label`) and `action` (`label`, `url` relative to the application, and `complete` = false when the filter it opens holds fewer values than the insight counts).
 */
abstract class Insight
{
    /**
     * @param  list<array{key: string, label: string, data: list<array{date: string, count: int}>}>  $series
     * @param  array{label: string, url: string, complete?: bool}|null  $action
     * @return array<string, mixed>
     */
    protected static function make(string $key, string $title, string $body, string $type, array $series, ?array $action): array
    {
        return [
            'key' => $key, 'title' => $title, 'body' => $body,
            'chart' => ['type' => $type, 'series' => $series, 'legend' => array_map(fn (array $one): array => ['key' => $one['key'], 'label' => $one['label']], $series)],
            'action' => $action,
        ];
    }

    /**
     * @param  list<string>  $days
     * @param  list<int|null>  $counts
     * @return list<array{date: string, count: int}>
     */
    protected static function points(array $days, array $counts): array
    {
        $points = [];
        foreach ($days as $index => $day) {
            $points[] = ['date' => $day, 'count' => (int) ($counts[$index] ?? 0)];
        }

        return $points;
    }

    /** The address of a report of the site over the same days, with the given query on top. */
    protected static function link(Website $site, array $period, string $section, array $query = []): string
    {
        $base = ['from' => $period['from'], 'to' => $period['to']] + ($period['compare'] ? ['compare' => $period['compare']] : []);

        return route('sites.section', ['website' => $site, 'section' => $section], false).'?'.http_build_query($query + $base);
    }

    protected static function number(int $value): string
    {
        return number_format($value, 0, '.', ',');
    }
}
