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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a goal with its first version. Checks no permission: the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class CreateGoal
{
    /** Active (not archived) goals a site may have. */
    public const MAX_ACTIVE = 5;

    public function __construct(private readonly RecordGoalVersion $record) {}

    /**
     * @return int The id of the new goal.
     *
     * @throws ValidationException on "name" when the site already has MAX_ACTIVE active goals.
     */
    public function __invoke(Website $site, GoalDefinition $definition): int
    {
        return DB::transaction(function () use ($site, $definition): int {
            // Serialises concurrent creations on the site row so the limit cannot be exceeded.
            DB::table('websites')->where('id', $site->id)->lockForUpdate()->first();
            if (DB::table('goals')->where('website_id', $site->id)->whereNull('archived_at')->count() >= self::MAX_ACTIVE) {
                throw ValidationException::withMessages(['name' => 'A site can have at most '.self::MAX_ACTIVE.' active goals. Archive one first.']);
            }
            $id = DB::table('goals')->insertGetId(['website_id' => $site->id, 'name' => $definition->name, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            ($this->record)($site->id, $id, 1, $definition);

            return $id;
        });
    }
}
