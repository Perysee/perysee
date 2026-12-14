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
 * Archives a funnel of the site; its history stays readable. Archiving an archived funnel changes nothing. Checks no
 * permission: the caller authorises the site first.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class ArchiveFunnel
{
    /**
     * @return int The id of the archived funnel.
     *
     * @throws RecordNotFoundException when the site has no such funnel.
     */
    public function __invoke(Website $site, int $funnelId): int
    {
        $funnel = DB::table('funnels')->where('website_id', $site->id)->where('id', $funnelId)->firstOrFail();
        if ($funnel->archived_at === null) {
            DB::table('funnels')->where('id', $funnelId)->whereNull('archived_at')->update(['archived_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }

        return $funnelId;
    }
}
