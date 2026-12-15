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
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Saves a new version of a funnel of the site; earlier versions and their reports stay available. Checks no
 * permission: the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class UpdateFunnel
{
    /**
     * @return int The number of the new version.
     *
     * @throws RecordNotFoundException when the site has no such funnel.
     * @throws FunnelArchived when the funnel is archived.
     */
    public function __invoke(Website $site, int $funnelId, FunnelDefinition $definition): int
    {
        return DB::transaction(function () use ($site, $funnelId, $definition): int {
            $current = DB::table('funnels')->where('website_id', $site->id)->where('id', $funnelId)->lockForUpdate()->firstOrFail();
            if ($current->archived_at !== null) {
                throw new FunnelArchived($funnelId);
            }
            $version = (int) $current->current_version + 1;
            DB::table('funnel_versions')->insert(['website_id' => $site->id, 'funnel_id' => $funnelId, 'version' => $version, 'steps' => $definition->stepsJson(), 'created_at' => now('UTC')]);
            DB::table('funnels')->where('id', $funnelId)->update(['name' => $definition->name, 'current_version' => $version, 'updated_at' => now('UTC')]);

            return $version;
        });
    }
}
