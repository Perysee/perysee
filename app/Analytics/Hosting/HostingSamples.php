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

declare(strict_types=1);

namespace App\Analytics\Hosting;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The few timings the hosting card needs and nothing else records: when the scheduler really ran, and how long the
 * aggregation passes took. They are kept in the application cache, not in the database, so that the idle tick keeps
 * its query budget; a cleared cache only means fewer samples for a while.
 */
final class HostingSamples
{
    public const BEATS = 'hosting:beats';

    public const PASSES = 'hosting:aggregations';

    /** Beats kept: half an hour at one a minute, enough for a median that one late tick does not move. */
    public const MAX_BEATS = 30;

    public const MAX_PASSES = 500;

    /** Records a run of the scheduler. It must never fail the tick. */
    public function beat(int $timestamp): void
    {
        try {
            $beats = Cache::get(self::BEATS, []);
            $beats = is_array($beats) ? $beats : [];
            $beats[] = $timestamp;
            Cache::put(self::BEATS, array_slice($beats, -self::MAX_BEATS), 86400);
        } catch (Throwable) {
            // A missing sample only makes the card less precise.
        }
    }

    /** Records an aggregation pass that consolidated events, kept 24 hours. It must never fail the pass. */
    public function pass(int $timestamp, int $durationMs, int $processed): void
    {
        try {
            $passes = Cache::get(self::PASSES, []);
            $passes = array_values(array_filter(is_array($passes) ? $passes : [], fn (array $pass): bool => $pass[0] > $timestamp - 86400));
            $passes[] = [$timestamp, $durationMs, $processed];
            Cache::put(self::PASSES, array_slice($passes, -self::MAX_PASSES), 86400);
        } catch (Throwable) {
        }
    }

    /**
     * The median minutes between two runs of the scheduler over the last ones, or null with fewer than three runs.
     */
    public function cronMinutes(): ?float
    {
        $beats = Cache::get(self::BEATS, []);
        if (! is_array($beats) || count($beats) < 3) {
            return null;
        }
        sort($beats);
        $gaps = [];
        for ($i = 1; $i < count($beats); $i++) {
            $gaps[] = ($beats[$i] - $beats[$i - 1]) / 60;
        }
        sort($gaps);
        $middle = intdiv(count($gaps), 2);

        return count($gaps) % 2 ? $gaps[$middle] : ($gaps[$middle - 1] + $gaps[$middle]) / 2;
    }

    /** @return array{passes: int, average_ms: int, longest_ms: int}|null the passes of the last 24 hours, null when none was measured */
    public function aggregations(int $now): ?array
    {
        $passes = Cache::get(self::PASSES, []);
        $passes = array_values(array_filter(is_array($passes) ? $passes : [], fn (array $pass): bool => $pass[0] > $now - 86400));
        if ($passes === []) {
            return null;
        }
        $durations = array_column($passes, 1);

        return ['passes' => count($passes), 'average_ms' => (int) round(array_sum($durations) / count($durations)), 'longest_ms' => max($durations)];
    }
}
