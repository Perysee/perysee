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

    /**
     * One pixel between two local days, both included: its totals, one count per day (days without a load at 0) and
     * every campaign, the busiest first. The figures of the read API.
     *
     * @return array{totals: array{loads: int, proxied: int}, series: list<array{date: string, loads: int}>, campaigns: list<array{campaign: string, loads: int}>}
     */
    public function between(int $pixelId, string $from, string $to): array
    {
        $rows = DB::table('pixel_daily')->where('pixel_id', $pixelId)->whereBetween('stat_date', [$from, $to])
            ->get(['stat_date', 'campaign', 'loads', 'proxied']);
        $totals = ['loads' => 0, 'proxied' => 0];
        $days = [];
        $campaigns = [];
        foreach ($rows as $row) {
            $loads = (int) $row->loads;
            $totals['loads'] += $loads;
            $totals['proxied'] += (int) $row->proxied;
            $date = substr((string) $row->stat_date, 0, 10);
            $days[$date] = ($days[$date] ?? 0) + $loads;
            if ($row->campaign !== '') {
                $campaigns[$row->campaign] = ($campaigns[$row->campaign] ?? 0) + $loads;
            }
        }
        $series = [];
        for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
            $series[] = ['date' => $day->format('Y-m-d'), 'loads' => $days[$day->format('Y-m-d')] ?? 0];
        }
        arsort($campaigns);
        $list = [];
        foreach ($campaigns as $campaign => $loads) {
            $list[] = ['campaign' => (string) $campaign, 'loads' => $loads];
        }

        return ['totals' => $totals, 'series' => $series, 'campaigns' => $list];
    }

    /**
     * The e-mail pixels of a site between two local days, both included: totals, one count per day (days without a
     * load at 0) and every campaign with its part through a mail image proxy, the busiest first; loads without a
     * campaign come last, as the campaign ''.
     *
     * @return array{totals: array{loads: int, proxied: int}, series: list<array{date: string, loads: int}>, campaigns: list<array{campaign: string, loads: int, proxied: int}>}
     */
    public function emails(int $websiteId, string $from, string $to): array
    {
        $rows = DB::table('pixel_daily')->join('pixels', 'pixels.id', '=', 'pixel_daily.pixel_id')
            ->where('pixel_daily.website_id', $websiteId)->where('pixels.purpose', 'email')->whereBetween('pixel_daily.stat_date', [$from, $to])
            ->get(['pixel_daily.stat_date', 'pixel_daily.campaign', 'pixel_daily.loads', 'pixel_daily.proxied']);
        $totals = ['loads' => 0, 'proxied' => 0];
        $days = [];
        $campaigns = [];
        foreach ($rows as $row) {
            $loads = (int) $row->loads;
            $proxied = (int) $row->proxied;
            $totals['loads'] += $loads;
            $totals['proxied'] += $proxied;
            $date = substr((string) $row->stat_date, 0, 10);
            $days[$date] = ($days[$date] ?? 0) + $loads;
            $campaigns[$row->campaign] ??= ['campaign' => (string) $row->campaign, 'loads' => 0, 'proxied' => 0];
            $campaigns[$row->campaign]['loads'] += $loads;
            $campaigns[$row->campaign]['proxied'] += $proxied;
        }
        $series = [];
        for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
            $series[] = ['date' => $day->format('Y-m-d'), 'loads' => $days[$day->format('Y-m-d')] ?? 0];
        }
        $list = array_values($campaigns);
        usort($list, fn (array $a, array $b): int => [$a['campaign'] === '', $b['loads']] <=> [$b['campaign'] === '', $a['loads']]);

        return ['totals' => $totals, 'series' => $series, 'campaigns' => $list];
    }
}
