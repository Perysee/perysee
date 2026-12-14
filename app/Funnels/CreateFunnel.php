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

namespace App\Funnels;

use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\DB;

/**
 * Creates a funnel with its first version. Checks no permission: the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class CreateFunnel
{
    /** @return int The id of the new funnel. */
    public function __invoke(Website $site, FunnelDefinition $definition): int
    {
        return DB::transaction(function () use ($site, $definition): int {
            $id = DB::table('funnels')->insertGetId(['website_id' => $site->id, 'name' => $definition->name, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('funnel_versions')->insert(['website_id' => $site->id, 'funnel_id' => $id, 'version' => 1, 'steps' => $definition->stepsJson(), 'created_at' => now('UTC')]);

            return $id;
        });
    }
}
