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
 * Where a goal with a monthly target stands: what the month has, what an even pace would have by today, and where
 * that pace ends. Sessions that convert where sessions are measured, hits otherwise.
 */
class GoalTargets
{
    /**
     * @return array{monthly: int, done: int, expected: int, projected: int, month: string}|null
     */
    public function progress(Website $site, object $goal): ?array
    {
        $monthly = (int) ($goal->monthly_target ?? 0);
        if ($monthly === 0) {
            return null;
        }
        $today = now($site->timezone);
        $column = $site->tracking_mode === 'sessions' ? 'conversions' : 'hits';
        $done = (int) DB::table('stats_goal_daily')->where('website_id', $site->id)->where('goal_id', $goal->id)
            ->whereBetween('stat_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])->sum($column);

        return ['monthly' => $monthly, 'done' => $done, 'expected' => (int) round($monthly * $today->day / $today->daysInMonth), 'projected' => (int) round($done * $today->daysInMonth / $today->day), 'month' => $today->format('F')];
    }
}
