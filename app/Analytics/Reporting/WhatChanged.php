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

/**
 * The one value of a breakdown that moved the most between two periods, or nothing when nothing moved enough to
 * deserve a sentence. Both lists hold rows of `value`, `label` and `count`.
 */
class WhatChanged
{
    /** A move counts from this share of the larger period, and never under this many hits. */
    private const SHARE = 0.10;

    private const FLOOR = 5;

    /**
     * @param  list<array{value: string, label?: string, count: int}>  $current
     * @param  list<array{value: string, label?: string, count: int}>  $previous
     * @return array{value: string, label: string, direction: string, delta: int, percent: int|null, is_new: bool, current: int, previous: int}|null
     */
    public function describe(array $current, array $previous): ?array
    {
        if ($current === [] || $previous === []) {
            return null;
        }
        $before = array_column($previous, 'count', 'value');
        $now = array_column($current, 'count', 'value');
        $labels = array_column($previous, 'label', 'value') + array_column($current, 'label', 'value');
        $threshold = max(self::FLOOR, self::SHARE * max(array_sum($now), array_sum($before)));

        $best = null;
        foreach (array_keys($now + $before) as $value) {
            $delta = (int) ($now[$value] ?? 0) - (int) ($before[$value] ?? 0);
            if (abs($delta) >= $threshold && ($best === null || abs($delta) > abs($best['delta']))) {
                $best = ['value' => (string) $value, 'delta' => $delta];
            }
        }
        if ($best === null) {
            return null;
        }
        $was = (int) ($before[$best['value']] ?? 0);

        return [
            'value' => $best['value'],
            'label' => (string) ($labels[$best['value']] ?? $best['value']),
            'direction' => $best['delta'] > 0 ? 'up' : 'down',
            'delta' => $best['delta'],
            'percent' => $was > 0 ? (int) round($best['delta'] / $was * 100) : null,
            'is_new' => $was === 0,
            'current' => (int) ($now[$best['value']] ?? 0),
            'previous' => $was,
        ];
    }
}
