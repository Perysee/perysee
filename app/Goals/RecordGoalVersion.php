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

namespace App\Goals;

use App\Analytics\Aggregation\Goals;
use App\Analytics\Reporting\ReportCache;
use Illuminate\Support\Facades\DB;

/**
 * Writes one version of a goal and queues the count of the events that already exist. Runs inside the caller's
 * transaction.
 *
 * @internal
 */
final class RecordGoalVersion
{
    public function __construct(private readonly Goals $goals) {}

    public function __invoke(int $siteId, int $goalId, int $version, GoalDefinition $definition): void
    {
        // A new version renames the goal and restarts its counts: the cached reports of the site are read again.
        app(ReportCache::class)->bump($siteId);
        $snapshot = (int) DB::table('events')->where('website_id', $siteId)->max('id');
        DB::table('goal_versions')->insert(['website_id' => $siteId, 'goal_id' => $goalId, 'version' => $version, 'type' => $definition->type, 'value' => $definition->value, 'threshold' => $definition->threshold, 'match_mode' => $definition->match, 'snapshot_id' => $snapshot, 'created_at' => now('UTC')]);
        // Events that already exist are counted by the scheduler; later ones by the aggregator.
        $this->goals->queueBackfill($siteId, $goalId, $version, $snapshot);
    }
}
