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

namespace App\Analytics\Insights;

use App\Models\Website;
use Illuminate\Support\Carbon;

/** Relative links from the insights of a report back into the reports of the same site, for the same period and filters. */
class JourneyLinks
{
    /**
     * The period of a report job as the reports read it from a request: local dates, and the filters.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function period(array $payload): array
    {
        $zone = $payload['timezone'] ?? 'UTC';
        $from = Carbon::parse($payload['from'], 'UTC')->setTimezone($zone);
        $to = Carbon::parse($payload['to'], 'UTC')->setTimezone($zone)->subDay();
        $query = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        if (($payload['filters'] ?? []) !== []) {
            $query['filters'] = $payload['filters'];
        }

        return $query;
    }

    /** @param  array<string, mixed>  $query */
    public static function to(Website $site, string $route, array $query): string
    {
        return route($route, [$site], false).($query === [] ? '' : '?'.http_build_query($query));
    }
}
