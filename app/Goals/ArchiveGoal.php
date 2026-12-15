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

use App\Analytics\Reporting\ReportCache;
use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Archives a goal of the site: it stops counting and frees a place under CreateGoal::MAX_ACTIVE, and its history
 * stays readable. Archiving an archived goal changes nothing. Checks no permission: the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class ArchiveGoal
{
    /**
     * @return int The id of the archived goal.
     *
     * @throws RecordNotFoundException when the site has no such goal.
     */
    public function __invoke(Website $site, int $goalId): int
    {
        $goal = DB::table('goals')->where('website_id', $site->id)->where('id', $goalId)->firstOrFail();
        if ($goal->archived_at === null) {
            DB::table('goals')->where('id', $goalId)->whereNull('archived_at')->update(['archived_at' => now('UTC'), 'updated_at' => now('UTC')]);
            app(ReportCache::class)->bump($site->id);
        }

        return $goalId;
    }
}
