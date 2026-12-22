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

use App\Analytics\Reporting\RowTrends;
use App\Models\Website;

/** Campaigns: the campaign whose sessions convert the best on the first goal, with its views day by day. */
final class BestCampaign extends Insight
{
    /** Sessions a campaign needs before its conversion rate is compared. */
    public const MIN_SESSIONS = 5;

    /**
     * @param  list<array<string, mixed>>  $campaigns  rows with `label`, `sessions`, `goalConversions`, `series`, `values`
     * @param  array{id: int, name: string}|null  $goal
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, array $campaigns, ?array $goal): ?array
    {
        if ($goal === null) {
            return null;
        }
        $best = null;
        foreach ($campaigns as $row) {
            if (($row['sessions'] ?? 0) >= self::MIN_SESSIONS && $row['goalConversions'] !== null && $row['goalConversions'] > 0 && $row['series'] !== null) {
                $rate = $row['goalConversions'] / $row['sessions'];
                if ($best === null || $rate > $best[0]) {
                    $best = [$rate, $row];
                }
            }
        }
        if ($best === null) {
            return null;
        }
        [$rate, $row] = $best;
        $days = app(RowTrends::class)->days($period);

        return self::make('best-campaign', __(':campaign converts best', ['campaign' => $row['label']]),
            __(':percent % of its sessions reach ":goal".', ['percent' => (int) round($rate * 100), 'goal' => $goal['name']]),
            'bars', [['key' => 'views', 'label' => __('Views per day'), 'data' => self::points($days, $row['series'])]],
            ['label' => __('Filter on :campaign', ['campaign' => $row['label']]), 'url' => self::link($site, $period, 'campaigns', ['filters' => ['campaign' => $row['values']]])]);
    }
}
