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

use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Saves a new version of a goal of the site; earlier versions and their counts stay available. Checks no permission:
 * the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class UpdateGoal
{
    public function __construct(private readonly RecordGoalVersion $record) {}

    /**
     * @return int The number of the new version.
     *
     * @throws RecordNotFoundException when the site has no such goal.
     * @throws GoalArchived when the goal is archived.
     */
    public function __invoke(Website $site, int $goalId, GoalDefinition $definition): int
    {
        return DB::transaction(function () use ($site, $goalId, $definition): int {
            $current = DB::table('goals')->where('website_id', $site->id)->where('id', $goalId)->lockForUpdate()->firstOrFail();
            if ($current->archived_at !== null) {
                throw new GoalArchived($goalId);
            }
            $version = (int) $current->current_version + 1;
            ($this->record)($site->id, $goalId, $version, $definition);
            DB::table('goals')->where('id', $goalId)->update(['name' => $definition->name, 'current_version' => $version, 'updated_at' => now('UTC')]);

            return $version;
        });
    }
}
