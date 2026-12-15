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

namespace App\Analytics\Pixels;

use Illuminate\Support\Facades\DB;

/**
 * The loads of pixels over the last days, read from pixel_daily in one query: totals, the part through a mail image
 * proxy, one count per day and the busiest campaigns. Loads are not people: a reader who opens an e-mail twice, or
 * a mail client that fetches the images ahead, counts each time.
 */
final class PixelStats
{
    public const DAYS = 30;

    public const CAMPAIGNS = 5;

    /**
     * @param  list<int>  $pixelIds
     * @param  array<int, string>  $fromByPixel  the first local day of each pixel's period (Y-m-d), by pixel id
     * @return array<int, array{loads: int, proxied: int, last: ?string, days: array<string, int>, campaigns: list<array{campaign: string, loads: int}>}>
     */
    public function for(array $pixelIds, array $fromByPixel): array
    {
        if ($pixelIds === []) {
            return [];
        }
        $rows = DB::table('pixel_daily')->whereIn('pixel_id', $pixelIds)->where('stat_date', '>=', min($fromByPixel))
            ->get(['pixel_id', 'stat_date', 'campaign', 'loads', 'proxied']);
        $stats = [];
        foreach ($pixelIds as $id) {
            $stats[$id] = ['loads' => 0, 'proxied' => 0, 'last' => null, 'days' => [], 'campaigns' => []];
        }
        $campaigns = [];
        foreach ($rows as $row) {
            $id = (int) $row->pixel_id;
            $date = substr((string) $row->stat_date, 0, 10);
            if (! isset($stats[$id]) || $date < $fromByPixel[$id]) {
                continue;
            }
            $loads = (int) $row->loads;
            $stats[$id]['loads'] += $loads;
            $stats[$id]['proxied'] += (int) $row->proxied;
            $stats[$id]['days'][$date] = ($stats[$id]['days'][$date] ?? 0) + $loads;
            $stats[$id]['last'] = max($stats[$id]['last'] ?? '', $date);
            if ($row->campaign !== '') {
                $campaigns[$id][$row->campaign] = ($campaigns[$id][$row->campaign] ?? 0) + $loads;
            }
        }
        foreach ($campaigns as $id => $counts) {
            arsort($counts);
            foreach (array_slice($counts, 0, self::CAMPAIGNS, true) as $campaign => $loads) {
                $stats[$id]['campaigns'][] = ['campaign' => (string) $campaign, 'loads' => $loads];
            }
        }

        return $stats;
    }
}
